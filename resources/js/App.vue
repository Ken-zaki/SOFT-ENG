<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import axios from 'axios';
import { clearAuthState, onAuthStateChange } from './auth';
import NotificationToasts from './components/NotificationToasts.vue';
import { cacheSnapshot, flush, listOperations, pendingCount, startOfflineSync } from './offline/operations';
import { useNotifications } from './composables/useNotifications';
const route = useRoute();
const router = useRouter();
const authenticated = ref(Boolean(localStorage.getItem('sinag_token')));
const user = ref(JSON.parse(localStorage.getItem('sinag_user') || 'null'));
const isAdmin = computed(() => user.value?.role === 'admin');
const online = ref(navigator.onLine);
const pendingSync = ref(0);
const logoMark = '/brand/logo-mark.svg';
const { notify } = useNotifications();
let offlineNoticeShown = false;
function handleOnline() {
    online.value = true;
    offlineNoticeShown = false;
}
async function handleOffline() {
    online.value = false;
    if (offlineNoticeShown || !(await pendingCount())) return;
    offlineNoticeShown = true;
    notify('info', "You're offline. Changes will be saved on this device.");
}
window.addEventListener('online', handleOnline);
window.addEventListener('offline', handleOffline);
let stopAuthState;
let stopOfflineSync;
let refreshTimer;
async function refreshOfflineState() {
    const before = await listOperations();
    pendingSync.value = await pendingCount();
    if (!navigator.onLine || !authenticated.value) return;
    try {
        const { data } = await axios.get('/api/sync/snapshot');
        await cacheSnapshot(data);
    } catch { /* cached data remains authoritative while offline */ }
    await flush();
    pendingSync.value = await pendingCount();
    const after = await listOperations();
    const synced = after.filter((operation) => operation.status === 'synced' && before.find((candidate) => candidate.opId === operation.opId)?.status !== 'synced').length;
    const needsReview = after.filter((operation) => ['needs_review', 'blocked'].includes(operation.status) && before.find((candidate) => candidate.opId === operation.opId)?.status !== operation.status).length;
    if (synced) notify('success', `${synced} change${synced === 1 ? '' : 's'} synced`);
    if (needsReview) notify('warning', `${needsReview} change${needsReview === 1 ? '' : 's'} need review`, { actionLabel: 'Open Sync status', action: () => router.push('/sync') });
}
function scheduleOfflineRefresh() {
    window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => refreshOfflineState(), 50);
}
onMounted(async () => {
    stopAuthState = onAuthStateChange((state) => {
        authenticated.value = state.authenticated;
        user.value = state.user ?? null;
        pendingSync.value = 0;
    });
    if (!authenticated.value) return;
    stopOfflineSync = startOfflineSync();
    window.addEventListener('sinag:queue-changed', scheduleOfflineRefresh);
    try {
        const { data } = await axios.get('/api/me');
        user.value = data;
        localStorage.setItem('sinag_user', JSON.stringify(data));
        await refreshOfflineState();
    } catch { clearAuthState('session-expired'); }
});
async function logout() {
    try { await axios.post('/api/logout'); } catch { /* local cleanup is authoritative */ } finally {
        clearAuthState('logout');
        authenticated.value = false;
        user.value = null;
        pendingSync.value = 0;
        await router.replace('/login');
    }
}
onUnmounted(() => {
    stopAuthState?.();
    stopOfflineSync?.();
    window.clearTimeout(refreshTimer);
    window.removeEventListener('online', handleOnline);
    window.removeEventListener('offline', handleOffline);
    window.removeEventListener('sinag:queue-changed', scheduleOfflineRefresh);
});
</script>
<template>
    <div v-if="authenticated" class="app-shell">
        <NotificationToasts />
        <aside v-if="authenticated" class="sidebar">
            <div class="brand"><span class="brand-mark"><img :src="logoMark" alt=""></span><span>SINAG</span></div>
            <p class="eyebrow">ASSET OPERATIONS</p>
            <nav><RouterLink to="/">Dashboard</RouterLink><RouterLink to="/assets">Inventory</RouterLink><RouterLink to="/damaged-items">Damaged</RouterLink><RouterLink to="/scan">Scan</RouterLink><RouterLink to="/transactions">Transactions</RouterLink><template v-if="isAdmin"><RouterLink to="/users">Users</RouterLink><RouterLink to="/categories">Categories</RouterLink><RouterLink to="/sync">Sync</RouterLink></template></nav>
            <div v-if="user" class="user-summary"><strong>{{ user.name }}</strong><small>{{ user.role }}</small></div>
            <button class="logout" @click="logout">Sign out</button>
        </aside>
        <main class="main-content">
            <header class="topbar"><div><p class="eyebrow">INSTITUTIONAL ASSET MANAGEMENT</p><h1>{{ route.path === '/assets' ? 'Inventory' : route.path === '/transactions' ? 'Transactions' : route.path === '/scan' ? 'Scan' : 'Operations overview' }}</h1></div><span :class="['status-dot', { offline: !online }]">● {{ online ? 'Online' : 'Offline' }}<small v-if="pendingSync"> · {{ pendingSync }} pending sync</small></span></header>
            <RouterView />
        </main>
    </div>
    <main v-else class="auth-layout"><NotificationToasts /><RouterView /></main>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import axios from 'axios';
import { useNotifications } from '../composables/useNotifications';
const status = ref({ counts: {} }); const failed = ref([]);
const { notify } = useNotifications();
async function load() { status.value = (await axios.get('/api/sync-events')).data; failed.value = (await axios.get('/api/sync-events/failed')).data.data; }
async function retry(id) {
    try { await axios.post(`/api/sync-events/${id}/retry`); await load(); notify('success', 'Sync retry queued'); } catch (exception) { notify('error', exception.response?.data?.message ?? 'Unable to retry sync.'); }
}
async function retryAll() {
    try { await axios.post('/api/sync-events/retry-all'); await load(); notify('success', 'Sync retries queued'); } catch (exception) { notify('error', exception.response?.data?.message ?? 'Unable to retry sync.'); }
}
onMounted(load);
</script>
<template><section class="page"><div class="toolbar"><div><p class="eyebrow">INTEGRATION</p><h2>Google Sheets sync</h2></div><button class="primary compact" @click="retryAll">Retry all failed</button></div><div class="stat-grid"><article class="stat-card"><span>Pending</span><strong>{{ status.counts.pending ?? 0 }}</strong></article><article class="stat-card"><span>Failed</span><strong>{{ status.counts.failed ?? 0 }}</strong></article><article class="stat-card"><span>Synced</span><strong>{{ status.counts.synced ?? 0 }}</strong></article></div><div class="panel table-wrap"><table><thead><tr><th>Entity</th><th>Attempts</th><th>Error</th><th></th></tr></thead><tbody><tr v-for="event in failed" :key="event.id"><td>{{ event.entity_type }}</td><td>{{ event.attempts }}</td><td>{{ event.last_error }}</td><td><button class="text-link" @click="retry(event.id)">Retry</button></td></tr><tr v-if="!failed.length"><td colspan="4" class="empty">No failed events.</td></tr></tbody></table></div></section></template>

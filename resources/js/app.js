import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import axios from 'axios';
import App from './App.vue';
import Dashboard from './views/Dashboard.vue';
import Assets from './views/Assets.vue';
import AssetDetail from './views/AssetDetail.vue';
import Login from './views/Login.vue';
import Scan from './views/Scan.vue';
import Transactions from './views/Transactions.vue';
import Users from './views/Users.vue';
import Sync from './views/Sync.vue';
import Categories from './views/Categories.vue';
import DamagedItems from './views/DamagedItems.vue';
import { clearAuthState } from './auth';

axios.defaults.headers.common.Accept = 'application/json';
axios.interceptors.request.use((config) => {
    const token = localStorage.getItem('sinag_token');
    if (token) config.headers.Authorization = `Bearer ${token}`;
    return config;
});

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', component: Dashboard, meta: { requiresAuth: true } },
        { path: '/assets', component: Assets, meta: { requiresAuth: true } },
        { path: '/assets/new', component: AssetDetail, meta: { requiresAuth: true } },
        { path: '/assets/:id', component: AssetDetail, meta: { requiresAuth: true } },
        { path: '/login', component: Login, meta: { guestOnly: true } },
        { path: '/scan/:token', component: Scan, meta: { requiresAuth: true } },
        { path: '/scan', component: Scan, meta: { requiresAuth: true } },
        { path: '/transactions', component: Transactions, meta: { requiresAuth: true } },
        { path: '/users', component: Users, meta: { requiresAuth: true, admin: true } },
        { path: '/sync', component: Sync, meta: { requiresAuth: true, admin: true } },
        { path: '/categories', component: Categories, meta: { requiresAuth: true, admin: true } },
        { path: '/damaged-items', component: DamagedItems, meta: { requiresAuth: true } },
    ],
});

router.beforeEach((to) => {
    if (to.meta.requiresAuth && !localStorage.getItem('sinag_token')) return '/login';
    if (to.meta.admin && JSON.parse(localStorage.getItem('sinag_user') || 'null')?.role !== 'admin') return '/';
    if (to.meta.guestOnly && localStorage.getItem('sinag_token')) return '/';
});

axios.interceptors.response.use(undefined, (error) => {
    const isLoginRequest = error.config?.url?.endsWith('/api/login');
    if (error.response?.status === 401 && !isLoginRequest && router.currentRoute.value.path !== '/login') {
        clearAuthState('session-expired');
        router.replace({ path: '/login', query: { message: 'Session expired' } });
    }

    return Promise.reject(error);
});

createApp(App).use(router).mount('#app');

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));
}

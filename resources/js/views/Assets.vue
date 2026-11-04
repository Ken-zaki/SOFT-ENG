<script setup>
import { onMounted, ref } from 'vue';
import axios from 'axios';
import { useRouter } from 'vue-router';
import QrCodePanel from '../components/QrCodePanel.vue';
import { cacheSnapshot, listCachedAssets, listCachedCategories, listOperations } from '../offline/operations';
const assets = ref([]); const search = ref(''); const loading = ref(true); const error = ref(''); const categories = ref([]); const categoryId = ref(''); const hasDamaged = ref(false);
const qr = ref(null); const pendingAssetIds = ref(new Set());
const router = useRouter();
async function load() { loading.value = true; error.value = ''; try { const { data } = await axios.get('/api/assets', { params: { search: search.value, category_id: categoryId.value, has_damaged: hasDamaged.value ? 1 : undefined } }); assets.value = data.data; } catch { assets.value = await listCachedAssets(); error.value = assets.value.length ? 'Offline inventory. Pending changes are shown locally.' : 'Unable to load inventory.'; } finally { pendingAssetIds.value = new Set((await listOperations()).filter((operation) => ['pending', 'syncing'].includes(operation.status)).map((operation) => operation.payload.asset_id || operation.payload.id)); loading.value = false; } }
async function loadCategories() { try { categories.value = (await axios.get('/api/categories')).data; } catch { categories.value = await listCachedCategories(); if (!categories.value.length) error.value = 'Unable to load categories.'; } }
function refreshAfterQueue() { load(); }
function showQr(asset) { qr.value = asset; }
function printQr() { window.print(); }
function isPending(asset) { return pendingAssetIds.value.has(asset.id); }
onMounted(() => { loadCategories(); load(); window.addEventListener('sinag:queue-changed', refreshAfterQueue); });
</script>
<template>
    <section class="page"><div class="toolbar"><div><p class="eyebrow">CATALOG</p><h2>All inventory</h2></div><div class="toolbar-actions"><input v-model="search" @keyup.enter="load" placeholder="Search code or name…"><select v-model="categoryId" @change="load"><option value="">All categories</option><option v-for="category in categories" :value="category.id" :key="category.id">{{ category.name }}</option></select><label class="filter-check"><input v-model="hasDamaged" type="checkbox" @change="load"> Has damaged units</label><button class="primary compact" @click="load">Search</button><RouterLink class="primary compact" to="/assets/new">Add item</RouterLink></div></div><p v-if="error" class="error">{{ error }} <button class="text-link" @click="load">Retry</button></p><div class="panel table-wrap"><table><thead><tr><th>Asset</th><th>Code</th><th>Stock</th><th>Damaged</th><th>Maintenance</th><th>Status</th><th>QR</th></tr></thead><tbody><tr v-if="loading"><td colspan="7" class="empty">Loading inventory…</td></tr><tr v-else-if="!assets.length"><td colspan="7" class="empty">No assets found.</td></tr>    <tr v-for="asset in assets" :key="asset.id" class="clickable" @click="router.push(`/assets/${asset.id}`)"><td><strong>{{ asset.name }}</strong><small>{{ asset.category?.name ?? 'Uncategorized' }}</small><span v-if="isPending(asset)" class="badge">Pending sync</span></td><td class="mono">{{ asset.asset_code }}</td><td>{{ asset.available_quantity }} / {{ asset.total_quantity }}</td><td><span v-if="asset.damaged_quantity > 0" class="damage-badge">{{ asset.damaged_quantity }} damaged</span><span v-else>0</span></td><td>{{ asset.maintenance_quantity }}</td><td><span :class="['status', asset.status]">{{ asset.status }}</span></td><td><button class="text-link" @click.stop="showQr(asset)">View QR</button></td></tr></tbody></table></div><div v-if="qr" class="panel"><div class="panel-heading"><div><p class="eyebrow">PERMANENT IDENTIFIER</p><h2>{{ qr.name }}</h2></div></div><QrCodePanel :token="qr.qr_token" :name="qr.name" :asset-code="qr.asset_code" /></div></section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import axios from 'axios';

const assets = ref([]);
const search = ref('');
const loading = ref(true);
const error = ref('');
async function load() {
    loading.value = true;
    error.value = '';
    try {
        assets.value = (await axios.get('/api/damaged-items', { params: { search: search.value } })).data.data;
    } catch {
        error.value = 'Unable to load damaged items.';
    } finally {
        loading.value = false;
    }
}
onMounted(load);
</script>
<template>
    <section class="page">
        <div class="toolbar"><div><p class="eyebrow">EXCEPTIONS</p><h2>Damaged items</h2></div><div class="toolbar-actions"><input v-model="search" @keyup.enter="load" placeholder="Search code or name…"><button class="primary compact" @click="load">Search</button></div></div>
        <p v-if="error" class="error">{{ error }} <button class="text-link" @click="load">Retry</button></p>
        <div class="panel table-wrap">
            <p v-if="loading" class="empty">Loading damaged items…</p>
            <p v-else-if="!assets.length" class="empty">No damaged items.</p>
            <table v-else><thead><tr><th>Item</th><th>Damaged</th><th>History</th></tr></thead><tbody><tr v-for="asset in assets" :key="asset.id"><td><RouterLink class="text-link" :to="`/assets/${asset.id}`">{{ asset.name }}</RouterLink><small>{{ asset.asset_code }} · {{ asset.category?.name }}</small></td><td><span class="damage-badge">{{ asset.damaged_quantity }}</span></td><td>{{ asset.transactions?.length ?? 0 }} record(s)</td></tr></tbody></table>
        </div>
    </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import axios from 'axios';
const data = ref({ totals: {}, recent_transactions: [] });
onMounted(async () => { data.value = (await axios.get('/api/dashboard')).data; });
</script>
<template>
    <section class="page"><div class="stat-grid"><article class="stat-card"><span>Total assets</span><strong>{{ data.totals.assets ?? '—' }}</strong><small>Across all locations</small></article><article class="stat-card accent"><span>Available</span><strong>{{ data.totals.available ?? '—' }}</strong><small>Ready for assignment</small></article><article class="stat-card"><span>Borrowed</span><strong>{{ data.totals.borrowed ?? '—' }}</strong><small>Currently in use</small></article><article class="stat-card"><span>Maintenance</span><strong>{{ data.totals.maintenance ?? '—' }}</strong><small>Requires attention</small></article></div>
        <div class="panel"><div class="panel-heading"><div><p class="eyebrow">ACTIVITY</p><h2>Recent transactions</h2></div><RouterLink class="text-link" to="/assets">View inventory →</RouterLink></div><div v-if="data.recent_transactions?.length" class="activity-list"><div v-for="item in data.recent_transactions" :key="item.id" class="activity-row"><span class="badge">{{ item.type }}</span><div><strong>{{ item.asset?.name }}</strong><p>{{ item.user?.name }} · {{ new Date(item.created_at).toLocaleDateString() }}</p></div></div></div><p v-else class="empty">No transactions recorded yet.</p></div>
    </section>
</template>

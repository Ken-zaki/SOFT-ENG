<script setup>
import { onMounted, ref, watch } from 'vue';
import axios from 'axios';
const transactions = ref([]);
const filter = ref('');
async function load() { transactions.value = (await axios.get('/api/transactions', { params: filter.value ? { type: filter.value } : {} })).data.data; }
onMounted(load);
watch(filter, load);
</script>
<template><section class="page"><div class="toolbar"><div><p class="eyebrow">ACTIVITY</p><h2>Transaction history</h2></div><select v-model="filter"><option value="">All transaction types</option><option value="borrow">Borrow</option><option value="return">Return</option><option value="issue">Issue / use</option><option value="receive">Receive stock</option><option value="adjust">Adjust stock</option><option value="transfer">Transfer</option><option value="donation">Donation</option></select></div><div class="panel table-wrap"><table><thead><tr><th>Asset</th><th>Type</th><th>Quantity</th><th>Borrower</th><th>Date</th></tr></thead><tbody><tr v-for="item in transactions" :key="item.id"><td>{{ item.asset?.name }}</td><td><span class="badge">{{ item.type }}</span></td><td>{{ item.quantity }}</td><td>{{ item.user?.name }}</td><td>{{ new Date(item.created_at).toLocaleDateString() }}</td></tr><tr v-if="!transactions.length"><td colspan="5" class="empty">No transactions recorded.</td></tr></tbody></table></div></section></template>

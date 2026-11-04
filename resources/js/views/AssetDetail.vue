<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import axios from 'axios';
import QrCodePanel from '../components/QrCodePanel.vue';
import { generateQrToken } from '../utils/qrToken';
import { cacheAsset, getCachedAsset, getOperation, listCachedCategories, listOperations, submitOperation } from '../offline/operations';
import { useNotifications } from '../composables/useNotifications';

const route = useRoute();
const router = useRouter();
const currentUser = ref(JSON.parse(localStorage.getItem('sinag_user') || 'null'));
const isAdmin = computed(() => currentUser.value?.role === 'admin');
const asset = ref(null);
const pendingAsset = ref(false);
const categories = ref([]);
const error = ref('');
const formErrors = ref({});
const categoriesError = ref('');
const loading = ref(true);
const form = reactive({ asset_code: '', name: '', category_id: '', location: '', description: '', status: 'available', total_quantity: 1, qr_token: generateQrToken() });
const transaction = reactive({ type: 'borrow', quantity: 1, damaged_quantity: 0, destination: '', notes: '', return_condition: 'usable' });
const damageForm = reactive({ type: 'send_to_repair', quantity: 1, notes: '', source_state: 'damaged' });
const damageSheet = ref('');
const submitting = ref(false);
const saving = ref(false);
const submissionId = ref(null);
const transactionOperationId = ref(null);
const damageOperationId = ref(null);
const maintenanceOperationId = ref(null);
const damageErrors = ref({});
const { notify } = useNotifications();
const maintenance = reactive({ title: '', description: '', cost: '' });
const damageHistory = computed(() => (asset.value?.transactions ?? []).filter((item) => item.damaged_quantity > 0 || ['send_to_repair', 'mark_repaired', 'write_off'].includes(item.type)));
const returnSummary = computed(() => {
    const returned = Number(transaction.quantity) || 0;
    const damaged = Number(transaction.damaged_quantity) || 0;
    return `Returning ${returned}: ${Math.max(0, returned - damaged)} good, ${damaged} damaged`;
});

async function load() {
    loading.value = true;
    error.value = '';
    categoriesError.value = '';
    try { categories.value = (await axios.get('/api/categories')).data; } catch { categories.value = await listCachedCategories(); categoriesError.value = categories.value.length ? 'Offline categories.' : 'Unable to load categories.'; }
    if (route.params.id) {
        try {
            asset.value = (await axios.get(`/api/assets/${route.params.id}`)).data;
            Object.assign(form, asset.value);
        } catch {
            asset.value = await getCachedAsset(route.params.id);
            if (asset.value) Object.assign(form, asset.value);
            else error.value = 'Unable to load this item.';
        }
        pendingAsset.value = (await listOperations()).some((operation) => ['pending', 'syncing'].includes(operation.status) && operation.payload.id === route.params.id);
    }
    loading.value = false;
}
async function save() {
    if (saving.value) return;
    error.value = '';
    formErrors.value = {};
    if (!form.category_id) {
        formErrors.value.category_id = ['Select a category.'];
        return;
    }
    saving.value = true;
    try {
        const isCreate = !route.params.id;
        submissionId.value ??= crypto.randomUUID();
        const payload = isCreate
            ? { ...form, id: submissionId.value, total_quantity: Number(form.total_quantity || 1), qr_token: form.qr_token }
            : { id: route.params.id, name: form.name, category_id: form.category_id, location: form.location, description: form.description, status: form.status };
        const operations = await listOperations();
        const createOperation = operations.find((operation) => operation.type === 'asset.create' && operation.payload.id === (asset.value?.id || payload.id) && operation.status !== 'needs_review');
        const operation = await submitOperation(isCreate ? 'asset.create' : 'asset.update', payload, { opId: submissionId.value, dependsOn: createOperation ? [createOperation.opId] : [] });
        const result = await getOperation(operation.opId);
        if (result?.status === 'needs_review' || result?.status === 'blocked') {
            const failure = new Error(result.error || 'The server rejected this item.');
            failure.validationErrors = result.validationErrors ?? {};
            throw failure;
        }
        if (isCreate) {
            asset.value = { ...payload, available_quantity: payload.total_quantity, borrowed_quantity: 0, maintenance_quantity: 0, damaged_quantity: 0, category: categories.value.find((category) => category.id === payload.category_id) };
            await cacheAsset(asset.value);
            notify(result?.status === 'synced' ? 'success' : 'info', result?.status === 'synced' ? 'Item saved' : 'Saved on this device. It will sync when you’re back online.');
            await router.push(`/assets/${payload.id}`);
        } else {
            Object.assign(asset.value, payload);
            await cacheAsset(asset.value);
            notify(result?.status === 'synced' ? 'success' : 'info', result?.status === 'synced' ? 'Item saved' : 'Saved on this device. It will sync when you’re back online.');
        }
        submissionId.value = null;
    } catch (exception) {
        error.value = exception.response?.data?.message ?? exception.message ?? 'Unable to save asset.';
        formErrors.value = exception.response?.data?.errors ?? exception.validationErrors ?? {};
        notify('error', exception.response?.data?.message ?? exception.message ?? 'Unable to save asset.');
    } finally {
        saving.value = false;
    }
}
async function submitTransaction() {
    if (submitting.value) return;
    error.value = '';
    submitting.value = true;
    try {
        transactionOperationId.value ??= crypto.randomUUID();
        const operationId = transactionOperationId.value;
        const operations = await listOperations();
        const createOperation = operations.find((operation) => operation.type === 'asset.create' && operation.payload.id === asset.value.id && operation.status !== 'needs_review');
        const payload = { ...transaction, id: operationId, asset_id: asset.value.id, idempotency_key: operationId, occurred_at: new Date().toISOString(), type: asset.value.category?.name === 'Consumable' ? 'issue' : transaction.type };
        await submitOperation('transaction.create', payload, { opId: operationId, dependsOn: createOperation ? [createOperation.opId] : [] });
        const result = await getOperation(operationId);
        if (result?.status === 'needs_review' || result?.status === 'blocked') throw new Error(result.error || 'The server rejected this transaction.');
        applyOptimisticTransaction(payload);
        notify(result?.status === 'synced' ? 'success' : 'info', result?.status === 'synced' ? 'Transaction saved' : 'Saved on this device. It will sync when you’re back online.');
        transactionOperationId.value = null;
        if (result?.status === 'synced') await load();
    } catch (exception) {
        error.value = exception.response?.data?.message ?? 'Unable to record transaction.';
        notify('error', exception.response?.data?.message ?? exception.message ?? 'Unable to record transaction.');
    } finally {
        submitting.value = false;
    }
}
function openDamageSheet(type, source = 'damaged') {
    damageSheet.value = type;
    damageForm.type = type;
    damageForm.source_state = source;
    damageForm.quantity = 1;
    damageForm.notes = '';
    damageErrors.value = {};
}
async function submitDamage() {
    if (submitting.value) return;
    submitting.value = true;
    damageErrors.value = {};
    try {
        damageOperationId.value ??= crypto.randomUUID();
        const operationId = damageOperationId.value;
        const operations = await listOperations();
        const createOperation = operations.find((operation) => operation.type === 'asset.create' && operation.payload.id === asset.value.id && operation.status !== 'needs_review');
        const payload = { id: operationId, asset_id: asset.value.id, ...damageForm, idempotency_key: operationId, occurred_at: new Date().toISOString() };
        await submitOperation('transaction.create', payload, { opId: operationId, dependsOn: createOperation ? [createOperation.opId] : [] });
        const result = await getOperation(operationId);
        if (result?.status === 'needs_review' || result?.status === 'blocked') throw new Error(result.error || 'The server rejected this stock action.');
        applyOptimisticTransaction(payload);
        damageSheet.value = '';
        damageOperationId.value = null;
        notify(result?.status === 'synced' ? 'success' : 'info', result?.status === 'synced' ? 'Stock action saved' : 'Saved on this device. It will sync when you’re back online.');
        await load();
    } catch (exception) {
        damageErrors.value = exception.response?.data?.errors ?? {};
        error.value = exception.response?.data?.message ?? 'Unable to update damaged stock.';
        notify('error', exception.response?.data?.message ?? exception.message ?? 'Unable to update damaged stock.');
    } finally {
        submitting.value = false;
    }
}
async function submitMaintenance() {
    if (submitting.value) return;
    submitting.value = true;
    try {
        maintenanceOperationId.value ??= crypto.randomUUID();
        const operationId = maintenanceOperationId.value;
        const operations = await listOperations();
        const createOperation = operations.find((operation) => operation.type === 'asset.create' && operation.payload.id === asset.value.id && operation.status !== 'needs_review');
        await submitOperation('maintenance.create', { id: operationId, asset_id: asset.value.id, ...maintenance, idempotency_key: operationId, occurred_at: new Date().toISOString() }, { opId: operationId, dependsOn: createOperation ? [createOperation.opId] : [] });
        const result = await getOperation(operationId);
        if (result?.status === 'needs_review' || result?.status === 'blocked') throw new Error(result.error || 'The server rejected this maintenance record.');
        Object.assign(maintenance, { title: '', description: '', cost: '' });
        maintenanceOperationId.value = null;
        notify(result?.status === 'synced' ? 'success' : 'info', result?.status === 'synced' ? 'Maintenance saved' : 'Saved on this device. It will sync when you’re back online.');
    } catch (exception) {
        error.value = exception.response?.data?.message ?? 'Unable to record maintenance.';
        notify('error', exception.response?.data?.message ?? exception.message ?? 'Unable to record maintenance.');
    } finally {
        submitting.value = false;
    }
    function applyOptimisticTransaction(payload) {
        const quantity = Number(payload.quantity || 0);
        const damaged = Number(payload.damaged_quantity || 0);
        if (payload.type === 'borrow') { asset.value.available_quantity -= quantity; asset.value.borrowed_quantity += quantity; }
        if (payload.type === 'return') { asset.value.borrowed_quantity -= quantity; asset.value.available_quantity += quantity - damaged; asset.value.damaged_quantity += damaged; }
        if (payload.type === 'issue') { asset.value.available_quantity -= quantity; asset.value.total_quantity -= quantity; }
        if (payload.type === 'receive') { asset.value.total_quantity += quantity; asset.value.available_quantity += quantity; }
        if (payload.type === 'adjust') { const delta = payload.direction === 'decrease' ? -quantity : quantity; asset.value.total_quantity += delta; asset.value.available_quantity += delta; }
        if (payload.type === 'send_to_repair') { asset.value.damaged_quantity -= quantity; asset.value.maintenance_quantity += quantity; }
        if (payload.type === 'mark_repaired') { if (payload.source_state === 'maintenance') asset.value.maintenance_quantity -= quantity; else asset.value.damaged_quantity -= quantity; asset.value.available_quantity += quantity; }
        if (payload.type === 'write_off') { asset.value.damaged_quantity -= quantity; asset.value.total_quantity -= quantity; }
        cacheAsset(asset.value);
    }
}
onMounted(load);
</script>
<template>
    <section class="page">
        <p v-if="loading" class="empty">Loading item and categories…</p>
        <p v-if="categoriesError" class="error">{{ categoriesError }} <button class="text-link" @click="load">Retry</button></p>
        <p v-if="error" class="error">{{ error }} <button class="text-link" @click="load">Retry</button></p>
        <form v-if="!route.params.id || asset" class="panel form-panel" @submit.prevent="save">
            <div class="panel-heading"><div><p class="eyebrow">{{ route.params.id ? 'ASSET DETAILS' : 'NEW ASSET' }}</p><h2>{{ route.params.id ? asset.name : 'Add inventory item' }} <span v-if="pendingAsset" class="badge">Pending sync</span></h2></div><button class="primary" :disabled="saving || !form.name"><span v-if="saving" class="button-spinner" aria-hidden="true"></span>{{ saving ? 'Saving…' : route.params.id ? 'Save changes' : 'Create item' }}</button></div>
            <div class="form-grid"><label v-if="!route.params.id">Code<input v-model="form.asset_code" required><small v-if="formErrors.asset_code" class="error">{{ formErrors.asset_code[0] }}</small></label><label>Name<input v-model="form.name" required><small v-if="formErrors.name" class="error">{{ formErrors.name[0] }}</small></label><label>Category<select v-model="form.category_id" required><option value="" disabled>Select a category</option><option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option></select><small v-if="formErrors.category_id" class="error">{{ formErrors.category_id[0] }}</small></label><label v-if="!route.params.id">Initial quantity<input v-model.number="form.total_quantity" type="number" min="1" required><small v-if="formErrors.total_quantity" class="error">{{ formErrors.total_quantity[0] }}</small></label><label>Location<input v-model="form.location"><small v-if="formErrors.location" class="error">{{ formErrors.location[0] }}</small></label><label>Description<textarea v-model="form.description"></textarea><small v-if="formErrors.description" class="error">{{ formErrors.description[0] }}</small></label><label>Condition<select v-model="form.status"><option value="available">Available</option><option value="borrowed">Borrowed</option><option value="maintenance">Maintenance</option><option value="disposed">Disposed</option></select><small v-if="formErrors.status" class="error">{{ formErrors.status[0] }}</small></label></div>
        </form>
        <template v-if="asset">
            <div class="panel detail-grid"><div class="quantity-details"><p class="eyebrow">QUANTITY BREAKDOWN</p><div class="quantity-breakdown"><span class="quantity-tile total">Total <strong>{{ asset.total_quantity }}</strong></span><span class="quantity-tile available">Available <strong>{{ asset.available_quantity }}</strong></span><span class="quantity-tile borrowed">Borrowed <strong>{{ asset.borrowed_quantity }}</strong></span><span class="quantity-tile maintenance">Maintenance <strong>{{ asset.maintenance_quantity }}</strong></span><span v-if="asset.category?.name !== 'Consumable'" :class="['quantity-tile', { damaged: asset.damaged_quantity > 0 }]">Damaged <strong>{{ asset.damaged_quantity }}</strong></span></div></div><QrCodePanel :token="asset.qr_token" :name="asset.name" :asset-code="asset.asset_code" /></div>
            <div class="panel form-panel"><h2>{{ asset.category?.name === 'Consumable' ? 'Issue / use' : 'Borrow or return' }}</h2><form @submit.prevent="submitTransaction"><div class="form-grid"><label v-if="asset.category?.name !== 'Consumable'">Action<select v-model="transaction.type"><option value="borrow">Borrow</option><option value="return">Return</option></select></label><label>Quantity<input v-model.number="transaction.quantity" type="number" min="1"></label><label v-if="transaction.type === 'return' && asset.category?.name !== 'Consumable'">Damaged units<input v-model.number="transaction.damaged_quantity" type="number" min="0" :max="transaction.quantity"><small class="muted">{{ returnSummary }}</small><small v-if="transaction.damaged_quantity > 0" class="error">Notes are required for damaged units.</small></label><label v-if="transaction.type === 'return'">Notes<textarea v-model="transaction.notes"></textarea></label></div><button class="primary" :disabled="submitting">{{ submitting ? 'Saving…' : asset.category?.name === 'Consumable' ? 'Issue / use' : 'Record transaction' }}</button></form></div>
            <div v-if="asset.category?.name !== 'Consumable'" class="panel form-panel"><h2>Damaged stock actions</h2><div class="toolbar-actions"><button class="outline-button" @click="openDamageSheet('send_to_repair')">Send to repair</button><button class="outline-button" @click="openDamageSheet('mark_repaired', 'damaged')">Mark repaired</button><button class="outline-button" @click="openDamageSheet('mark_repaired', 'maintenance')">Repair maintenance</button><button v-if="isAdmin" class="danger-button" @click="openDamageSheet('write_off')">Write off</button></div></div>
            <div v-if="damageSheet" class="panel form-panel"><h2>{{ damageSheet === 'send_to_repair' ? 'Send to repair' : damageSheet === 'write_off' ? 'Write off damaged units' : 'Mark repaired' }}</h2><form @submit.prevent="submitDamage"><label>Quantity<input v-model.number="damageForm.quantity" type="number" min="1" required><small v-if="damageErrors.quantity" class="error">{{ damageErrors.quantity[0] }}</small></label><label v-if="damageSheet === 'mark_repaired'">Source<select v-model="damageForm.source_state"><option value="damaged">Damaged</option><option value="maintenance">Maintenance</option></select></label><label>Notes / reason<textarea v-model="damageForm.notes" required></textarea><small v-if="damageErrors.notes" class="error">{{ damageErrors.notes[0] }}</small></label><div class="toolbar-actions"><button type="button" class="text-link" @click="damageSheet = ''">Cancel</button><button class="primary" :disabled="submitting">{{ submitting ? 'Saving…' : 'Save action' }}</button></div></form></div>
            <div class="panel form-panel"><h2>Damage history</h2><p v-if="!damageHistory.length" class="empty">No damage records.</p><div v-for="item in damageHistory" :key="item.id" class="activity-row"><span class="badge">{{ item.type }}</span><div><strong>{{ item.damaged_quantity || item.quantity }} unit(s)</strong><p>{{ new Date(item.created_at).toLocaleDateString() }} · {{ item.user?.name }} · processed by {{ item.processor?.name }}</p><p>{{ item.notes || 'No notes' }}</p></div></div></div>
            <div class="panel form-panel"><h2>Maintenance</h2><form @submit.prevent="submitMaintenance"><div class="form-grid"><label>Title<input v-model="maintenance.title" required></label><label>Description<textarea v-model="maintenance.description"></textarea></label></div><button class="primary" :disabled="submitting">{{ submitting ? 'Saving…' : 'Report maintenance' }}</button></form></div>
        </template>
    </section>
</template>

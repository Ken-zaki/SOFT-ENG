<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import axios from 'axios';
import { useNotifications } from '../composables/useNotifications';

const categories = ref([]);
const loading = ref(true);
const error = ref('');
const success = ref('');
const form = reactive({ name: '' });
const formErrors = ref({});
const editingId = ref(null);
const editForm = reactive({ name: '' });
const editErrors = ref({});
const savingId = ref(null);
const deletingId = ref(null);
const deleteTarget = ref(null);
const isAdmin = computed(() => JSON.parse(localStorage.getItem('sinag_user') || 'null')?.role === 'admin');
const adding = ref(false);
const { notify } = useNotifications();

async function load() {
    loading.value = true;
    error.value = '';
    try {
        categories.value = (await axios.get('/api/categories')).data;
    } catch {
        error.value = 'Unable to load categories.';
    } finally {
        loading.value = false;
    }
}
function showSuccess(message) {
    success.value = message;
    window.setTimeout(() => { success.value = ''; }, 2500);
}
async function add() {
    if (adding.value) return;
    adding.value = true;
    formErrors.value = {};
    try {
        const { data } = await axios.post('/api/categories', { name: form.name.trim() });
        categories.value.push(data);
        categories.value.sort((left, right) => left.name.localeCompare(right.name));
        form.name = '';
        showSuccess('Category added.');
        notify('success', 'Category saved');
    } catch (exception) {
        formErrors.value = exception.response?.data?.errors ?? {};
        error.value = exception.response?.data?.message ?? 'Unable to add category.';
        notify('error', exception.response?.data?.message ?? 'Unable to add category.');
    } finally {
        adding.value = false;
    }
}
function beginRename(category) {
    editingId.value = category.id;
    editForm.name = category.name;
    editErrors.value = {};
}
function cancelRename() {
    editingId.value = null;
    editErrors.value = {};
}
async function saveRename(category) {
    editErrors.value = {};
    savingId.value = category.id;
    try {
        const { data } = await axios.put(`/api/categories/${category.id}`, { name: editForm.name.trim() });
        category.name = data.name;
        editingId.value = null;
        showSuccess('Category renamed.');
        notify('success', 'Category saved');
    } catch (exception) {
        editErrors.value = exception.response?.data?.errors ?? {};
        error.value = exception.response?.data?.message ?? 'Unable to rename category.';
        notify('error', exception.response?.data?.message ?? 'Unable to rename category.');
    } finally {
        savingId.value = null;
    }
}
function confirmDelete(category) {
    deleteTarget.value = category;
}
function cancelDelete() {
    deleteTarget.value = null;
}
async function remove() {
    const category = deleteTarget.value;
    if (!category) return;
    deletingId.value = category.id;
    try {
        await axios.delete(`/api/categories/${category.id}`);
        categories.value = categories.value.filter((item) => item.id !== category.id);
        deleteTarget.value = null;
        showSuccess('Category deleted.');
        notify('success', 'Category deleted');
    } catch (exception) {
        error.value = exception.response?.data?.message ?? 'Unable to delete category.';
        notify('error', exception.response?.data?.message ?? 'Unable to delete category.');
    } finally {
        deletingId.value = null;
    }
}
onMounted(load);
</script>

<template>
    <section class="page">
        <div><p class="eyebrow">ADMINISTRATION</p><h2>Manage categories</h2></div>
        <p v-if="error" class="error">{{ error }} <button class="text-link" @click="load">Retry</button></p>
        <p v-if="success" class="success" role="status">{{ success }}</p>
        <div v-if="isAdmin" class="panel form-panel">
            <form @submit.prevent="add">
                <label>New category<input v-model="form.name" maxlength="255" required><small v-if="formErrors.name" class="error">{{ formErrors.name[0] }}</small></label>
                <button class="primary" type="submit" :disabled="adding">{{ adding ? 'Saving…' : 'Add category' }}</button>
            </form>
        </div>
        <div class="panel table-wrap">
            <p v-if="loading" class="empty">Loading categories…</p>
            <p v-else-if="!categories.length" class="empty">No categories yet<span v-if="isAdmin">. Add one above.</span></p>
            <table v-else>
                <thead><tr><th>Name</th><th class="actions-heading">Actions</th></tr></thead>
                <tbody>
                    <tr v-for="category in categories" :key="category.id">
                        <td v-if="editingId !== category.id">{{ category.name }}</td>
                        <td v-else>
                            <input v-model="editForm.name" maxlength="255" required @keydown.enter.prevent="saveRename(category)" @keydown.esc="cancelRename">
                            <small v-if="editErrors.name" class="error">{{ editErrors.name[0] }}</small>
                        </td>
                        <td v-if="isAdmin" class="category-actions">
                            <template v-if="editingId === category.id">
                                <button class="outline-button" :disabled="savingId === category.id" @click="saveRename(category)">{{ savingId === category.id ? 'Saving…' : 'Save' }}</button>
                                <button class="outline-button" :disabled="savingId === category.id" @click="cancelRename">Cancel</button>
                            </template>
                            <template v-else>
                                <button class="outline-button" :disabled="deletingId === category.id" @click="beginRename(category)">Rename</button>
                                <button class="danger-button" :disabled="deletingId === category.id" @click="confirmDelete(category)">Delete</button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="deleteTarget" class="dialog-backdrop" role="presentation" @click.self="cancelDelete">
            <section class="dialog" role="alertdialog" aria-modal="true" :aria-label="`Delete ${deleteTarget.name}`">
                <h2>Delete {{ deleteTarget.name }}?</h2>
                <p class="muted">This cannot be undone.</p>
                <div class="dialog-actions">
                    <button class="outline-button" autofocus :disabled="deletingId === deleteTarget.id" @click="cancelDelete">Cancel</button>
                    <button class="danger-button" :disabled="deletingId === deleteTarget.id" @click="remove">{{ deletingId === deleteTarget.id ? 'Deleting…' : 'Delete' }}</button>
                </div>
            </section>
        </div>
    </section>
</template>

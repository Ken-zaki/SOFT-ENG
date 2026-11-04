<script setup>
import { onMounted, reactive, ref } from 'vue';
import axios from 'axios';
import { useNotifications } from '../composables/useNotifications';
const users = ref([]);
const form = reactive({ name: '', email: '', password: '', role: 'staff' });
const creating = ref(false);
const changingId = ref(null);
const { notify } = useNotifications();
async function load() { users.value = (await axios.get('/api/users')).data.data; }
async function create() {
    if (creating.value) return;
    creating.value = true;
    try {
        await axios.post('/api/users', form);
        Object.assign(form, { name: '', email: '', password: '', role: 'staff' });
        await load();
        notify('success', 'User saved');
    } catch (exception) {
        notify('error', exception.response?.data?.message ?? 'Unable to create user.');
    } finally {
        creating.value = false;
    }
}
async function toggle(user) {
    if (changingId.value) return;
    changingId.value = user.id;
    try {
        await axios.put(`/api/users/${user.id}`, { active: !user.active });
        await load();
        notify('success', user.active ? 'User disabled' : 'User enabled');
    } catch (exception) {
        notify('error', exception.response?.data?.message ?? 'Unable to update user.');
    } finally {
        changingId.value = null;
    }
}
onMounted(load);
</script>
<template><section class="page"><div><p class="eyebrow">ADMINISTRATION</p><h2>Users</h2></div><div class="panel form-panel"><form @submit.prevent="create"><div class="form-grid"><label>Name<input v-model="form.name" required></label><label>Email<input v-model="form.email" type="email" required></label><label>Password<input v-model="form.password" type="password" minlength="10" required></label><label>Role<select v-model="form.role"><option>staff</option><option>manager</option><option>admin</option></select></label></div><button class="primary" :disabled="creating">{{ creating ? 'Saving…' : 'Create user' }}</button></form></div><div class="panel table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr></thead><tbody><tr v-for="user in users" :key="user.id"><td>{{ user.name }}</td><td>{{ user.email }}</td><td>{{ user.role }}</td><td>{{ user.active ? 'Active' : 'Disabled' }}</td><td><button class="text-link" :disabled="changingId === user.id" @click="toggle(user)">{{ user.active ? 'Disable' : 'Enable' }}</button></td></tr></tbody></table></div></section></template>

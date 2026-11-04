<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import axios from 'axios';
import { setAuthState } from '../auth';
const router = useRouter();
const route = useRoute();
const form = reactive({ email: '', password: '' });
const error = ref(route.query.message || '');
const busy = ref(false);
const logoMark = '/brand/logo-mark.svg';
async function submit() {
    busy.value = true; error.value = '';
    try { const { data } = await axios.post('/api/login', form); setAuthState(data.token, data.user); await router.replace('/'); }
    catch (e) { error.value = e.response?.data?.message ?? 'Unable to sign in.'; }
    finally { form.password = ''; busy.value = false; }
}
</script>
<template>
    <section class="auth-card">
        <div class="brand auth-brand"><img :src="logoMark" alt="SINAG"><span>SINAG</span></div>
        <p class="eyebrow">ASSET OPERATIONS</p>
        <p class="eyebrow">SECURE ACCESS</p><h1>Welcome back</h1><p class="muted">Sign in to manage institutional assets.</p>
        <form @submit.prevent="submit"><label>Email<input v-model="form.email" type="email" required autocomplete="email"></label><label>Password<input v-model="form.password" type="password" required autocomplete="current-password"></label><p v-if="error" class="error">{{ error }}</p><button class="primary" :disabled="busy">{{ busy ? 'Signing in…' : 'Sign in' }}</button></form>
    </section>
</template>

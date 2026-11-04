<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Html5Qrcode } from 'html5-qrcode';
import axios from 'axios';

const route = useRoute();
const router = useRouter();
const asset = ref(null);
const error = ref('');
const scanning = ref(false);
let scanner;

async function loadAsset(token) {
    try {
        asset.value = (await axios.get(`/api/scan/${encodeURIComponent(token)}`)).data;
        if (route.params.token && asset.value?.id) router.replace(`/assets/${asset.value.id}`);
    } catch (exception) {
        error.value = exception.response?.data?.message ?? 'This QR code is invalid or unavailable.';
    }
}

async function stopScanner() {
    if (scanner && scanning.value) {
        await scanner.stop();
        scanner.clear();
        scanning.value = false;
    }
}

async function startScanner() {
    scanner = new Html5Qrcode('qr-reader');
    scanning.value = true;
    await scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: 250 }, async (decoded) => {
        let url;
        try {
            url = new URL(decoded);
        } catch {
            error.value = 'The scanned value is not a valid SINAG QR URL.';
            return;
        }
        if (url.origin !== window.location.origin || !url.pathname.startsWith('/scan/')) {
            error.value = 'This QR code does not belong to SINAG.';
            return;
        }
        await stopScanner();
        router.replace(url.pathname);
    }, () => {});
}

onMounted(async () => {
    if (route.params.token) await loadAsset(route.params.token);
    else await startScanner();
});

onUnmounted(stopScanner);
</script>
<template>
    <section class="page"><div><p class="eyebrow">QR IDENTIFICATION</p><h2>{{ asset ? 'Inventory details' : 'Scan inventory QR' }}</h2></div><div v-if="error" class="panel empty error">{{ error }}</div><div v-if="!asset && !route.params.token" class="panel"><div id="qr-reader"></div></div><div v-else-if="asset" class="panel panel-heading"><div><h2>{{ asset.name }}</h2><p class="muted">{{ asset.asset_code }} · {{ asset.location ?? 'No location' }}</p></div><div><strong>{{ asset.available_quantity }}</strong> available / <strong>{{ asset.total_quantity }}</strong> total</div></div><div v-else class="panel empty">Loading inventory…</div></section>
</template>

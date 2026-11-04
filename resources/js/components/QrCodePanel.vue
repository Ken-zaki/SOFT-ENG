<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import QRCode from 'qrcode';

const props = defineProps({
    token: { type: String, required: true },
    name: { type: String, required: true },
    assetCode: { type: String, required: true },
});

const canvas = ref(null);
const qrImage = ref('');
const publicUrl = import.meta.env.VITE_APP_PUBLIC_URL || window.location.origin;
const qrUrl = computed(() => `${publicUrl.replace(/\/$/, '')}/scan/${props.token}`);
const shareSupported = computed(() => typeof navigator !== 'undefined' && Boolean(navigator.share));

async function render() {
    qrImage.value = await QRCode.toDataURL(qrUrl.value, {
        errorCorrectionLevel: 'M',
        margin: 2,
        width: 800,
    });
    await nextTick();
}

function drawExport() {
    const exportCanvas = canvas.value;
    const context = exportCanvas.getContext('2d');
    exportCanvas.width = 1200;
    exportCanvas.height = 1480;
    context.fillStyle = '#fff';
    context.fillRect(0, 0, exportCanvas.width, exportCanvas.height);
    const image = new Image();
    image.src = qrImage.value;
    return new Promise((resolve) => {
        image.onload = () => {
            context.drawImage(image, 100, 160, 1000, 1000);
            context.fillStyle = '#245c45';
            context.fillRect(100, 40, 1000, 82);
            context.fillStyle = '#f7e6bd';
            context.font = 'bold 42px sans-serif';
            context.textAlign = 'left';
            context.fillText('SINAG', 145, 96);
            context.fillStyle = '#17231f';
            context.textAlign = 'center';
            context.font = 'bold 42px sans-serif';
            context.fillText(props.name, 600, 1280);
            context.font = '32px monospace';
            context.fillText(props.assetCode, 600, 1340);
            resolve(exportCanvas);
        };
    });
}

async function saveImage() {
    const exportCanvas = await drawExport();
    const link = document.createElement('a');
    link.download = `${props.assetCode}-qr.png`;
    link.href = exportCanvas.toDataURL('image/png');
    link.click();
}

function print() {
    window.print();
}

async function share() {
    const exportCanvas = await drawExport();
    const blob = await new Promise((resolve) => exportCanvas.toBlob(resolve, 'image/png'));
    if (blob && navigator.share) {
        await navigator.share({ title: props.name, text: props.assetCode, files: [new File([blob], `${props.assetCode}-qr.png`, { type: 'image/png' })] });
    }
}

onMounted(render);
</script>
<template>
    <div class="qr-panel">
        <span class="qr-plate-label">SINAG · Asset Operations</span>
        <img :src="qrImage" :alt="`QR code for ${name}`" class="qr-image">
        <strong>{{ name }}</strong>
        <span class="mono">{{ assetCode }}</span>
        <div class="qr-actions">
            <button class="primary compact" @click="saveImage">Save image</button>
            <button class="primary compact" @click="print">Print</button>
            <button v-if="shareSupported" class="primary compact" @click="share">Share</button>
        </div>
        <canvas ref="canvas" class="export-canvas"></canvas>
    </div>
</template>

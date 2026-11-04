import axios from 'axios';

const DB_NAME = 'sinag-offline';
const DB_VERSION = 1;
const stores = ['operations', 'assets', 'categories', 'meta'];
let flushPromise = null;

function openDb() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;
            stores.forEach((name) => {
                if (!db.objectStoreNames.contains(name)) {
                    db.createObjectStore(name, { keyPath: name === 'operations' ? 'opId' : 'id' });
                }

            });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function transaction(storeNames, mode, callback) {
    const db = await openDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(storeNames, mode);
        const result = callback(tx);
        tx.oncomplete = () => resolve(result);
        tx.onerror = () => reject(tx.error);
        tx.onabort = () => reject(tx.error);
    });
}

function requestResult(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

export async function listOperations() {
    return transaction(['operations'], 'readonly', (tx) => requestResult(tx.objectStore('operations').getAll()));
}

export async function pendingCount() {
    const operations = await listOperations();
    return operations.filter((operation) => ['pending', 'syncing'].includes(operation.status)).length;
}

export async function getOperation(opId) {
    return (await listOperations()).find((operation) => operation.opId === opId);
}

async function saveOperation(operation) {
    return transaction(['operations'], 'readwrite', (tx) => tx.objectStore('operations').put(operation));
}

export async function cacheAsset(asset) {
    if (!asset?.id) return;
    return transaction(['assets'], 'readwrite', (tx) => tx.objectStore('assets').put(asset));
}

export async function getCachedAsset(id) {
    return transaction(['assets'], 'readonly', (tx) => requestResult(tx.objectStore('assets').get(id)));
}

export async function listCachedAssets() {
    return transaction(['assets'], 'readonly', (tx) => requestResult(tx.objectStore('assets').getAll()));
}

export async function listCachedCategories() {
    return transaction(['categories'], 'readonly', (tx) => requestResult(tx.objectStore('categories').getAll()));
}

export async function cacheSnapshot(snapshot) {
    return transaction(['assets', 'categories', 'meta'], 'readwrite', (tx) => {
        const assetsStore = tx.objectStore('assets');
        snapshot.assets?.forEach((asset) => assetsStore.put(asset));
        snapshot.categories?.forEach((category) => tx.objectStore('categories').put(category));
        tx.objectStore('meta').put({ id: 'lastSnapshotAt', value: snapshot.server_time });
    });
}

function operationRequest(operation) {
    const { type, payload } = operation;
    if (type === 'asset.create') return axios.post('/api/assets', payload);
    if (type === 'asset.update') return axios.put(`/api/assets/${payload.id}`, payload);
    if (type === 'maintenance.create') return axios.post(`/api/assets/${payload.asset_id}/maintenance`, payload);
    return axios.post('/api/transactions', payload);
}

function isNetworkError(error) {
    return !error.response || error.code === 'ERR_NETWORK' || error.code === 'ECONNABORTED';
}

export async function submitOperation(type, payload, options = {}) {
    const opId = options.opId || payload.id || payload.idempotency_key || crypto.randomUUID();
    const operation = {
        opId,
        type,
        payload: { ...payload, id: payload.id || (type === 'asset.create' ? opId : undefined), idempotency_key: payload.idempotency_key || opId, occurred_at: payload.occurred_at || new Date().toISOString() },
        userId: JSON.parse(localStorage.getItem('sinag_user') || 'null')?.id ?? null,
        seq: Date.now() + Math.random(),
        createdAt: new Date().toISOString(),
        occurredAt: payload.occurred_at || new Date().toISOString(),
        status: 'pending',
        attempts: 0,
        dependsOn: options.dependsOn || [],
        error: null,
    };
    await saveOperation(operation);
    window.dispatchEvent(new CustomEvent('sinag:queue-changed'));
    if (navigator.onLine) await flush();
    return operation;
}

async function mark(operation, fields) {
    await saveOperation({ ...operation, ...fields });
    window.dispatchEvent(new CustomEvent('sinag:queue-changed'));
}

export async function flush() {
    if (flushPromise) return flushPromise;
    flushPromise = (async () => {
        const operations = (await listOperations()).sort((a, b) => a.seq - b.seq);
        for (const operation of operations) {
            if (!['pending', 'syncing'].includes(operation.status)) continue;
            const dependencies = operations.filter((candidate) => operation.dependsOn.includes(candidate.opId));
            if (dependencies.some((dependency) => ['needs_review', 'blocked'].includes(dependency.status))) {
                await mark(operation, { status: 'blocked', error: 'A required earlier operation needs review.' });
                operation.status = 'blocked';
                continue;
            }
            if (dependencies.some((dependency) => dependency.status !== 'synced')) continue;
            await mark(operation, { status: 'syncing', attempts: operation.attempts + 1 });
            operation.status = 'syncing';
            try {
                const response = await operationRequest(operation);
                await mark(operation, { status: 'synced', error: null, response: response.data });
                operation.status = 'synced';
                if (response.data?.id && response.data.id === operation.payload.id) await cacheAsset(response.data);
            } catch (error) {
                if (isNetworkError(error)) {
                    await mark(operation, { status: 'pending', error: 'Waiting for a network connection.' });
                    operation.status = 'pending';
                    break;
                }
                if (error.response?.status === 409 && error.response?.data?.code === 'idempotency_conflict') {
                    await mark(operation, { status: 'needs_review', error: error.response.data.message, validationErrors: error.response.data.errors ?? null });
                    operation.status = 'needs_review';
                } else if (error.response?.status === 401) {
                    await mark(operation, { status: 'pending', error: 'Session expired. Sign in to sync.' });
                    operation.status = 'pending';
                    break;
                } else {
                    await mark(operation, { status: 'needs_review', error: error.response?.data?.message || 'The server rejected this operation.', validationErrors: error.response?.data?.errors ?? null });
                    operation.status = 'needs_review';
                }
            }
        }
    })().finally(() => { flushPromise = null; });
    return flushPromise;
}

export function startOfflineSync() {
    const sync = () => { if (navigator.onLine) flush(); };
    window.addEventListener('online', sync);
    window.addEventListener('focus', sync);
    document.addEventListener('visibilitychange', sync);
    const timer = window.setInterval(sync, 60000);
    return () => {
        window.removeEventListener('online', sync);
        window.removeEventListener('focus', sync);
        document.removeEventListener('visibilitychange', sync);
        window.clearInterval(timer);
    };
}

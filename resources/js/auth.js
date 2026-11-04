const stateEvent = 'sinag:auth-state';
const channel = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel('sinag-auth');

export function setAuthState(token, user) {
    localStorage.setItem('sinag_token', token);
    localStorage.setItem('sinag_user', JSON.stringify(user));
    const state = { authenticated: true, user };
    window.dispatchEvent(new CustomEvent(stateEvent, { detail: state }));
    channel?.postMessage(state);
}

export function clearAuthState(reason = 'logout') {
    localStorage.removeItem('sinag_token');
    localStorage.removeItem('sinag_user');
    localStorage.setItem('sinag_auth_event', JSON.stringify({ reason, at: Date.now() }));
    localStorage.removeItem('sinag_auth_event');
    const state = { authenticated: false, reason };
    window.dispatchEvent(new CustomEvent(stateEvent, { detail: state }));
    channel?.postMessage(state);
}

export function onAuthStateChange(callback) {
    const handler = (event) => callback(event.detail);
    const storageHandler = (event) => {
        if (event.key === 'sinag_auth_event' && event.newValue) callback({ authenticated: false, reason: 'logout' });
    };
    const channelHandler = (event) => callback(event.data);
    window.addEventListener(stateEvent, handler);
    window.addEventListener('storage', storageHandler);
    channel?.addEventListener('message', channelHandler);

    return () => {
        window.removeEventListener(stateEvent, handler);
        window.removeEventListener('storage', storageHandler);
        channel?.removeEventListener('message', channelHandler);
    };
}

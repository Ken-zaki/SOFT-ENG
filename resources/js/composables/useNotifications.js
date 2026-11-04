import { reactive } from 'vue';

const notifications = reactive([]);
let nextId = 1;

function dismiss(id) {
    const index = notifications.findIndex((notification) => notification.id === id);
    if (index !== -1) notifications.splice(index, 1);
}

function notify(type, message, options = {}) {
    const allowedTypes = ['success', 'info', 'warning', 'error'];
    const notification = {
        id: nextId++,
        type: allowedTypes.includes(type) ? type : 'info',
        message,
        action: options.action ?? null,
        actionLabel: options.actionLabel ?? null,
    };

    notifications.unshift(notification);
    while (notifications.length > 3) notifications.pop();

    if (notification.type === 'success' || notification.type === 'info') {
        window.setTimeout(() => dismiss(notification.id), 4000);
    }

    return notification.id;
}

export function useNotifications() {
    return { notifications, notify, dismiss };
}

<script setup>
import { useNotifications } from '../composables/useNotifications';

const { notifications, dismiss } = useNotifications();
</script>

<template>
    <div class="notification-stack" aria-label="Notifications">
        <article
            v-for="notification in notifications"
            :key="notification.id"
            class="notification-toast"
            :class="`notification-${notification.type}`"
            :role="notification.type === 'error' ? 'alert' : 'status'"
            aria-live="polite"
        >
            <span class="notification-message">{{ notification.message }}</span>
            <button
                v-if="notification.action && notification.actionLabel"
                class="notification-action"
                type="button"
                @click="notification.action(); dismiss(notification.id)"
            >
                {{ notification.actionLabel }}
            </button>
            <button class="notification-close" type="button" aria-label="Dismiss notification" @click="dismiss(notification.id)">×</button>
        </article>
    </div>
</template>

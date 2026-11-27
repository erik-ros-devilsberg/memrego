<script setup>
import { computed } from 'vue';
import { useChatStore } from '../stores/chat.js';

// The header's entrance to the project's one chat, between the event feed and
// the account menu. A pill counts the messages new to the viewer (never a line
// in the event feed).
const props = defineProps({
    project: { type: String, required: true },
});

const chatStore = useChatStore();

const unread = computed(() => (chatStore.project === props.project ? chatStore.unread : 0));
const label = computed(() => (unread.value ? `Project chat, ${unread.value} unread` : 'Project chat'));
</script>

<template>
    <router-link
        :to="`/projects/${project}/chat`"
        class="btn app-header__button"
        :aria-label="label"
        title="Chat"
    >
        <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true">
            <path d="M3 3.5h12v8.5H7.5L4 15v-3H3z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" />
        </svg>
        <span v-if="unread" class="badge badge--count">{{ unread }}</span>
    </router-link>
</template>

<script setup>
import { computed } from 'vue';
import { useChatsStore } from '../stores/chats.js';

// The header's entrance to the viewer's chats with their agents in this
// project, between the event feed and the account menu. A pill counts the
// agents' messages not read yet (never a line in the event feed). Without an
// agent token on the project there is nobody to chat with: it shows disabled.
const props = defineProps({
    project: { type: String, required: true },
});

const chatsStore = useChatsStore();

const held = computed(() => chatsStore.project === props.project);
const enabled = computed(() => held.value && chatsStore.hasAgent);
const unread = computed(() => (enabled.value ? chatsStore.unread : 0));
const label = computed(() => (unread.value ? `Chat with your agents, ${unread.value} unread` : 'Chat with your agents'));
</script>

<template>
    <router-link
        v-if="enabled"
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
    <button
        v-else
        type="button"
        class="btn app-header__button"
        disabled
        aria-label="Chat with your agents"
        title="No agent token on this project"
    >
        <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true">
            <path d="M3 3.5h12v8.5H7.5L4 15v-3H3z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" />
        </svg>
    </button>
</template>

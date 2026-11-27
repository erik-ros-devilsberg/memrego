<script setup>
import { onMounted, onUnmounted, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { shortDate } from '../../../shared/dates.js';
import { useChatStore } from '../stores/chat.js';
import { useAuthStore } from '../../auth/stores/auth.js';

// The project's one chat, reached from the header's chat icon: every member and
// every agent on the project writes here. Agents report their progress each
// turn and read what came in on their next. Questions about the work belong in
// the comments of the story or work package, not here.
defineProps({
    slug: { type: String, required: true },
});

const chatStore = useChatStore();
const auth = useAuthStore();

const state = reactive({
    draft: '',
    sending: false,
    error: null,
});

onMounted(() => chatStore.open());
onUnmounted(() => chatStore.close());

// Who wrote it: "You", a person's name, or an agent and the person it acts for.
function sender(message) {
    const person = message.author?.name ?? 'A former member';
    if (message.sender === 'agent') return `${message.agent} for ${person}`;
    return message.author && message.author.id === auth.user?.id ? 'You' : person;
}

function when(value) {
    return value ? `${shortDate(value)} ${new Date(value).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })}` : '';
}

async function send() {
    const body = state.draft.trim();
    if (!body || state.sending) {
        return;
    }
    state.sending = true;
    state.error = null;
    try {
        await chatStore.send(body);
        state.draft = '';
    } catch (e) {
        state.error = e instanceof ApiError && e.status === 422 && e.body?.errors?.body
            ? e.body.errors.body[0]
            : 'Could not send the message. Please try again.';
    } finally {
        state.sending = false;
    }
}
</script>

<template>
    <div class="list-page">
        <div class="page-bar">
            <h2 class="page-bar__title">Chat</h2>
        </div>

        <section class="card stack">
            <p v-if="chatStore.timeline.length === 0" class="row__meta">No messages yet. The team and its agents talk here.</p>
            <ul v-else class="rows">
                <li v-for="message in chatStore.timeline" :key="message.id" class="row row--stack" data-chat-message>
                    <span class="row__meta">{{ sender(message) }} · {{ when(message.created_at) }}</span>
                    <p class="prose">{{ message.body }}</p>
                </li>
            </ul>

            <form class="inline-form" @submit.prevent="send">
                <label class="visually-hidden" for="chat-input">Message to the project chat</label>
                <input
                    id="chat-input"
                    v-model="state.draft"
                    class="field__input"
                    type="text"
                    maxlength="4000"
                    placeholder="Write to the team; questions go to the story's or work package's comments"
                    data-chat-input
                >
                <button type="submit" class="btn btn--primary" :disabled="state.sending || !state.draft.trim()">Send</button>
            </form>
            <p v-if="state.error" class="field__error">{{ state.error }}</p>
        </section>
    </div>
</template>

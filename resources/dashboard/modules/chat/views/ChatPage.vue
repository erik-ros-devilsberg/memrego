<script setup>
import { computed, onMounted, onUnmounted, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { shortDate } from '../../../shared/dates.js';
import { useChatsStore } from '../stores/chats.js';

// The chat between the viewer and their agent in this project, reached from the
// header's chat icon. Turn-based: the agent reports its progress each turn and
// reads the replies on its next one. Questions about the work belong in the
// comments of the story or work package, not here. With more than one agent
// token, the agents are listed on the left and choose the chat.
defineProps({
    slug: { type: String, required: true },
});

const chatsStore = useChatsStore();

const state = reactive({
    draft: '',
    sending: false,
    error: null,
});

const several = computed(() => chatsStore.chats.length > 1);
const agentName = computed(() => chatsStore.chats.find((c) => c.token_id === chatsStore.openId)?.name ?? 'Agent');

onMounted(() => chatsStore.open(chatsStore.openId));
onUnmounted(() => chatsStore.close());

function when(value) {
    return value ? `${shortDate(value)} ${new Date(value).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })}` : '';
}

async function choose(tokenId) {
    state.error = null;
    await chatsStore.open(tokenId);
}

async function send() {
    const body = state.draft.trim();
    if (!body || state.sending) {
        return;
    }
    state.sending = true;
    state.error = null;
    try {
        await chatsStore.send(body);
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

        <p v-if="!chatsStore.loaded" class="row__meta">Loading…</p>
        <p v-else-if="!chatsStore.hasAgent" class="row__meta">No agent token on this project. Make one under Settings, Agent tokens.</p>

        <div v-else :class="several ? 'columns columns--narrow-first' : 'stack'">
            <ul v-if="several" class="rows" data-chat-agents>
                <li v-for="chat in chatsStore.chats" :key="chat.token_id">
                    <button
                        type="button"
                        class="row row--link"
                        :class="{ 'row--selected': chat.token_id === chatsStore.openId }"
                        :aria-current="chat.token_id === chatsStore.openId ? 'true' : undefined"
                        @click="choose(chat.token_id)"
                    >
                        <span class="row__title">{{ chat.name }}</span><span v-if="chat.unread" class="badge badge--count">{{ chat.unread }}</span>
                    </button>
                </li>
            </ul>

            <section class="card stack">
                <p v-if="chatsStore.timeline.length === 0" class="row__meta">No messages yet. Your agent reports here each turn.</p>
                <ul v-else class="rows">
                    <li v-for="message in chatsStore.timeline" :key="message.id" class="row row--stack" data-chat-message>
                        <span class="row__meta">{{ message.sender === 'agent' ? agentName : 'You' }} · {{ when(message.created_at) }}</span>
                        <p class="prose">{{ message.body }}</p>
                    </li>
                </ul>

                <form class="inline-form" @submit.prevent="send">
                    <label class="visually-hidden" for="chat-input">Message to {{ agentName }}</label>
                    <input
                        id="chat-input"
                        v-model="state.draft"
                        class="field__input"
                        type="text"
                        maxlength="4000"
                        placeholder="Reply or steer; questions go to the story's or work package's comments"
                        data-chat-input
                    >
                    <button type="submit" class="btn btn--primary" :disabled="state.sending || !state.draft.trim()">Send</button>
                </form>
                <p v-if="state.error" class="field__error">{{ state.error }}</p>
            </section>
        </div>
    </div>
</template>

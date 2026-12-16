<script setup>
import { computed, onMounted, onUnmounted, reactive } from 'vue';
import { refusalText } from '../../../shared/refusal.js';
import { dayDate, shortDate, today } from '../../../shared/dates.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';
import { writtenBy } from '../../../shared/text.js';
import { useChatStore } from '../stores/chat.js';
import { useAuthStore } from '../../auth/stores/auth.js';
import { useProjectsStore } from '../../projects/stores/projects.js';

// The project's one chat, reached from the header's chat icon: every member and
// every agent on the project writes here. Agents report their progress each
// turn and read what came in on their next. Questions about the work belong in
// the comments of the story or work package, not here. A product owner or admin
// clears it up to a day, for everyone.
const props = defineProps({
    slug: { type: String, required: true },
});

const chatStore = useChatStore();
const auth = useAuthStore();

const state = reactive({
    draft: '',
    sending: false,
    error: null,
    clearing: false, // the clear dialog is open
    until: '', // the day picked in it
    busy: false,
    clearError: null,
});

const canClear = computed(() => useProjectsStore().find(props.slug)?.can?.clear_chat === true && chatStore.timeline.length > 0);

// What goes: the messages up to and including the picked day, by the viewer's
// own calendar. The last of them is what the server clears through, so exactly
// the number shown here goes, whatever comes in meanwhile.
const going = computed(() => (state.until
    ? chatStore.timeline.filter((message) => today(new Date(message.created_at)) <= state.until)
    : []));
const consequence = computed(() => {
    if (!state.until) return 'Pick the last day to clear. Its messages go too.';
    const count = going.value.length;
    if (!count) return `There are no messages up to ${dayDate(state.until)}.`;
    return `${count} message${count === 1 ? '' : 's'} up to and including ${dayDate(state.until)} will be removed for everyone, agents included. This cannot be undone.`;
});

function startClear() {
    Object.assign(state, { clearing: true, until: '', clearError: null });
}

async function clear() {
    state.busy = true;
    state.clearError = null;
    try {
        await chatStore.clear(going.value.at(-1).id);
        state.clearing = false;
    } catch {
        state.clearError = 'Could not clear the chat. Please try again.';
    } finally {
        state.busy = false;
    }
}

onMounted(() => chatStore.open());
onUnmounted(() => chatStore.close());

// Who wrote it: "You", a person's name, or an agent and the person it acts for.
function sender(message) {
    if (message.sender !== 'agent' && message.author && message.author.id === auth.user?.id) return 'You';
    return writtenBy(message, 'A former member');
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
        state.error = refusalText(e, 'Could not send the message. Please try again.');
    } finally {
        state.sending = false;
    }
}
</script>

<template>
    <div class="list-page">
        <div class="page-bar">
            <h2 class="page-bar__title">Chat</h2>
            <IconButton v-if="canClear" class="page-bar__end" icon="delete" label="Clear the chat up to a date" data-action="clear-chat" @click="startClear" />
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
                <button type="submit" class="btn btn--primary" :disabled="state.sending || !state.draft.trim()" data-action="send">Send</button>
            </form>
            <p v-if="state.error" class="field__error">{{ state.error }}</p>
        </section>

        <ConfirmDialog
            v-if="state.clearing"
            title="Clear the chat"
            :message="consequence"
            confirm-label="Remove messages"
            :confirm-disabled="!going.length || state.busy"
            @confirm="clear"
            @cancel="state.clearing = false"
        >
            <label class="field">
                <span class="field__label">Up to and including</span>
                <input v-model="state.until" class="field__input" type="date" name="until" :max="today()" />
            </label>
            <p v-if="state.clearError" class="field__error" role="alert">{{ state.clearError }}</p>
        </ConfirmDialog>
    </div>
</template>

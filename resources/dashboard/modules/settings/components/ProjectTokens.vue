<script setup>
import { onMounted, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useTokensStore } from '../stores/tokens.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

// The token rows and the can_create meta are the tokens store's; the component
// keeps only its own state: the inline error, the create form's draft, the
// one-time reveals, the token being renamed with its draft, and the token
// awaiting a revoke confirmation. The reveals
// (plaintext by token id) are deliberately ephemeral: the store keeps only
// metadata, so a reload drops the secret and it can never be resurrected.
const tokensStore = useTokensStore();

const state = reactive({
    error: null,
    creating: false,
    name: '',
    description: '',
    password: '',
    reveals: {},
    renamingId: null,
    renameDraft: '',
    pendingRevoke: null,
});

onMounted(() => tokensStore.load(props.slug));

// The owner turns off (or on) that a human developer sends the sprint to
// review; a refused change puts the box back.
async function setHumanSendsToReview(t, event) {
    state.error = null;
    try {
        await tokensStore.update(t.id, { human_sends_to_review: event.target.checked });
    } catch {
        event.target.checked = t.human_sends_to_review;
        state.error = 'Could not change the setting. Please try again.';
    }
}

// Rename a token in place: the name is the agent's, shown in chat and comments.
function startRename(t) {
    state.error = null;
    state.renamingId = t.id;
    state.renameDraft = t.name;
}

async function rename() {
    const name = state.renameDraft.trim();
    if (!name) {
        return;
    }
    state.error = null;
    try {
        await tokensStore.update(state.renamingId, { name });
        state.renamingId = null;
    } catch (e) {
        report(e);
    }
}

function report(e) {
    state.error = e instanceof ApiError && e.body?.errors
        ? Object.values(e.body.errors)[0]?.[0] ?? 'Could not save.'
        : 'Could not save.';
}

function openCreate() {
    state.error = null;
    state.name = '';
    state.description = '';
    state.password = '';
    state.creating = true;
}

async function create() {
    state.error = null;
    if (!state.name || !state.password) {
        return;
    }
    try {
        // The store applies the metadata row and hands back the one-time
        // plaintext, revealed on that token's card until Done is clicked.
        const { token, plainText } = await tokensStore.create({
            name: state.name,
            description: state.description || null,
            password: state.password,
        });
        state.password = '';
        state.reveals[token.id] = { plainText, copied: false };
        state.creating = false;
    } catch (e) {
        report(e);
    }
}

function formatDate(value) {
    return value ? new Date(value).toLocaleDateString() : '';
}

async function copy(token) {
    const reveal = state.reveals[token.id];
    if (!reveal) {
        return;
    }
    try {
        await navigator.clipboard.writeText(reveal.plainText);
        reveal.copied = true;
    } catch {
        // Clipboard unavailable (e.g. no permission): the value stays on screen
        // so it can still be selected and copied by hand.
    }
}

// Dismiss a token's one-time reveal, showing its normal details from then on.
function done(token) {
    delete state.reveals[token.id];
}

async function revoke() {
    const token = state.pendingRevoke;
    state.pendingRevoke = null;
    if (!token) {
        return;
    }
    state.error = null;
    try {
        await tokensStore.revoke(token.id);
    } catch (e) {
        report(e);
    }
}
</script>

<template>
    <div class="project-tokens">
        <p v-if="tokensStore.loading" class="row__meta">Loading tokens…</p>
        <p v-else-if="tokensStore.error" class="field__error">Could not load tokens.</p>

        <template v-else>
            <p v-if="state.error && !state.creating" class="field__error">{{ state.error }}</p>

            <ul v-if="tokensStore.items.length" class="rows">
                <li v-for="t in tokensStore.items" :key="t.id" :class="['row', { 'row--stack': state.reveals[t.id] }]">
                    <!-- Just created: show only the one-time secret + Done. The
                         normal details appear once Done is clicked. -->
                    <template v-if="state.reveals[t.id]">
                        <span class="row__title">{{ t.name }}</span>
                        <span class="row__meta">Copy this token now — it won’t be shown again.</span>
                        <div class="secret">
                            <code class="secret__value">{{ state.reveals[t.id].plainText }}</code>
                            <button type="button" class="btn" @click="copy(t)">{{ state.reveals[t.id].copied ? 'Copied' : 'Copy' }}</button>
                        </div>
                        <div class="form__actions">
                            <button type="button" class="btn btn--primary" @click="done(t)">Done</button>
                        </div>
                    </template>

                    <template v-else>
                        <form v-if="state.renamingId === t.id" class="form row__main" aria-label="Rename token" @submit.prevent="rename">
                            <input class="field__input" name="name" aria-label="New agent name" maxlength="255" v-model="state.renameDraft" required>
                            <div class="form__actions">
                                <button type="button" class="btn" @click="state.renamingId = null">Cancel</button>
                                <button type="submit" class="btn btn--primary" :disabled="!state.renameDraft.trim()">Save</button>
                            </div>
                        </form>
                        <div v-else class="row__main">
                            <span class="row__title">{{ t.name }}</span>
                            <span v-if="t.description" class="row__meta">{{ t.description }}</span>
                            <span class="row__meta">
                                {{ t.owner?.name }} · created {{ formatDate(t.created_at) }}<template v-if="t.expires_at"> · expires {{ formatDate(t.expires_at) }}</template> · last used {{ t.last_used_at ? formatDate(t.last_used_at) : 'never' }}
                            </span>
                            <label v-if="t.can?.configure" class="checklist__item">
                                <input
                                    type="checkbox"
                                    name="human_sends_to_review"
                                    :checked="t.human_sends_to_review"
                                    @change="setHumanSendsToReview(t, $event)"
                                />
                                A human developer sends the sprint to review
                            </label>
                            <span v-else-if="t.human_sends_to_review" class="row__meta">A human developer sends the sprint to review</span>
                        </div>
                        <div v-if="state.renamingId !== t.id && (t.can?.rename || t.can?.revoke)" class="segmented">
                            <IconButton v-if="t.can?.rename" icon="edit" label="Rename token" @click="startRename(t)" />
                            <IconButton v-if="t.can?.revoke" icon="delete" label="Revoke token" @click="state.pendingRevoke = t" />
                        </div>
                    </template>
                </li>
            </ul>
            <p v-else class="row__meta">No agent tokens for this project yet.</p>

            <div v-if="tokensStore.canCreate" class="action-group">
                <IconButton icon="add" label="New token" @click="openCreate" />
            </div>
        </template>

        <div v-if="state.creating" class="modal-overlay" @click.self="state.creating = false">
            <div class="modal" role="dialog" aria-modal="true" aria-label="New agent token">
                <button type="button" class="modal__close" aria-label="Close" @click="state.creating = false">&times;</button>
                <h3 class="modal__heading">New agent token</h3>
                <p class="modal__message">The agent's name is how the agent shows up in chat and comments, next to yours.</p>
                <form class="form" @submit.prevent="create">
                    <label class="field">
                        <span class="field__label">Agent name</span>
                        <input class="field__input" name="name" aria-label="Agent name" placeholder="e.g. Builder" maxlength="255" v-model="state.name" required>
                    </label>
                    <label class="field">
                        <span class="field__label">Description (optional)</span>
                        <textarea
                            class="field__input"
                            name="description"
                            aria-label="Token description"
                            v-model="state.description"
                            rows="2"
                        ></textarea>
                    </label>
                    <label class="field">
                        <span class="field__label">Your password</span>
                        <input
                            class="field__input"
                            type="password"
                            name="password"
                            aria-label="Current password"
                            autocomplete="current-password"
                            v-model="state.password"
                            required
                        >
                    </label>
                    <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="state.creating = false">Cancel</button>
                        <button type="submit" class="btn btn--primary">Create</button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmDialog
            v-if="state.pendingRevoke"
            title="Revoke token"
            :message="`Revoke “${state.pendingRevoke.name}”? Any agent using it stops working immediately. This cannot be undone.`"
            confirm-label="Revoke"
            @confirm="revoke"
            @cancel="state.pendingRevoke = null"
        />
    </div>
</template>

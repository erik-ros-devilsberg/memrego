<script setup>
import { onMounted, reactive, ref } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useTokensStore } from '../stores/tokens.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

// The token list + its can_create meta come from the shared store; the slug is
// fixed for the component's life, so one reactive bucket drives the view.
const tokensStore = useTokensStore();
const bucket = tokensStore.for(props.slug);

const error = ref(null);

// The owner turns off (or on) that a human developer sends the sprint to
// review; a refused change puts the box back.
async function setHumanSendsToReview(t, event) {
    error.value = null;
    try {
        await tokensStore.update(props.slug, t.id, { human_sends_to_review: event.target.checked });
    } catch {
        event.target.checked = t.human_sends_to_review;
        error.value = 'Could not change the setting. Please try again.';
    }
}

// The create-form state.
const creating = ref(false);
const newName = ref('');
const newDescription = ref('');

// One-time plaintext reveals, keyed by token id: { plainText, copied }. This is
// deliberately component-local and ephemeral — the store keeps only metadata, so
// a reload drops the secret and it can never be resurrected.
const reveals = reactive({});

onMounted(() => tokensStore.load(props.slug));

function report(e) {
    error.value = e instanceof ApiError && e.body?.errors
        ? Object.values(e.body.errors)[0]?.[0] ?? 'Could not save.'
        : 'Could not save.';
}

function openCreate() {
    error.value = null;
    newName.value = '';
    newDescription.value = '';
    creating.value = true;
}

async function create() {
    error.value = null;
    if (!newName.value) {
        return;
    }
    try {
        // The store appends the metadata row and hands back the one-time
        // plaintext, which we reveal on that token's card until Done is clicked.
        const { token, plainText } = await tokensStore.create(props.slug, {
            name: newName.value,
            description: newDescription.value || null,
        });
        reveals[token.id] = { plainText, copied: false };
        creating.value = false;
    } catch (e) {
        report(e);
    }
}

function formatDate(value) {
    return value ? new Date(value).toLocaleDateString() : '';
}

async function copy(token) {
    const reveal = reveals[token.id];
    if (!reveal) {
        return;
    }
    try {
        await navigator.clipboard.writeText(reveal.plainText);
        reveal.copied = true;
    } catch {
        // Clipboard unavailable (e.g. no permission) — the value stays on screen
        // so it can still be selected and copied by hand.
    }
}

// Dismiss a token's one-time reveal, showing its normal details from then on.
function done(token) {
    delete reveals[token.id];
}

// The token awaiting a revoke confirmation, or null when the dialog is closed.
const pendingRevoke = ref(null);

async function revoke() {
    const token = pendingRevoke.value;
    pendingRevoke.value = null;
    if (!token) {
        return;
    }
    error.value = null;
    try {
        await tokensStore.revoke(props.slug, token.id);
    } catch (e) {
        report(e);
    }
}
</script>

<template>
    <div class="project-tokens">
        <p v-if="bucket.loading" class="row__meta">Loading tokens…</p>
        <p v-else-if="bucket.error" class="field__error">Could not load tokens.</p>

        <template v-else>
            <p v-if="error && !creating" class="field__error">{{ error }}</p>

            <ul v-if="bucket.tokens.length" class="rows">
                <li v-for="t in bucket.tokens" :key="t.id" :class="['row', { 'row--stack': reveals[t.id] }]">
                    <!-- Just created: show only the one-time secret + Done. The
                         normal details appear once Done is clicked. -->
                    <template v-if="reveals[t.id]">
                        <span class="row__title">{{ t.name }}</span>
                        <span class="row__meta">Copy this token now — it won’t be shown again.</span>
                        <div class="secret">
                            <code class="secret__value">{{ reveals[t.id].plainText }}</code>
                            <button type="button" class="btn" @click="copy(t)">{{ reveals[t.id].copied ? 'Copied' : 'Copy' }}</button>
                        </div>
                        <div class="form__actions">
                            <button type="button" class="btn btn--primary" @click="done(t)">Done</button>
                        </div>
                    </template>

                    <template v-else>
                        <div class="row__main">
                            <span class="row__title">{{ t.name }}</span>
                            <span v-if="t.description" class="row__meta">{{ t.description }}</span>
                            <span class="row__meta">
                                {{ t.owner?.name }} · created {{ formatDate(t.created_at) }} · last used {{ t.last_used_at ? formatDate(t.last_used_at) : 'never' }}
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
                        <IconButton v-if="t.can?.revoke" icon="delete" label="Revoke token" @click="pendingRevoke = t" />
                    </template>
                </li>
            </ul>
            <p v-else class="row__meta">No agent tokens for this project yet.</p>

            <div v-if="bucket.canCreate" class="action-group">
                <IconButton icon="add" label="New token" @click="openCreate" />
            </div>
        </template>

        <div v-if="creating" class="modal-overlay" @click.self="creating = false">
            <div class="modal" role="dialog" aria-modal="true" aria-label="New agent token">
                <button type="button" class="modal__close" aria-label="Close" @click="creating = false">&times;</button>
                <h3 class="modal__heading">New agent token</h3>
                <form class="form" @submit.prevent="create">
                    <label class="field">
                        <span class="field__label">Name</span>
                        <input class="field__input" name="name" aria-label="Token name" placeholder="e.g. laptop agent" v-model="newName" required>
                    </label>
                    <label class="field">
                        <span class="field__label">Description (optional)</span>
                        <textarea
                            class="field__input"
                            name="description"
                            aria-label="Token description"
                            v-model="newDescription"
                            rows="2"
                        ></textarea>
                    </label>
                    <p v-if="error" class="field__error" role="alert">{{ error }}</p>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="creating = false">Cancel</button>
                        <button type="submit" class="btn btn--primary">Create</button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmDialog
            v-if="pendingRevoke"
            title="Revoke token"
            :message="`Revoke “${pendingRevoke.name}”? Any agent using it stops working immediately. This cannot be undone.`"
            confirm-label="Revoke"
            @confirm="revoke"
            @cancel="pendingRevoke = null"
        />
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { apiGet, apiPost, apiDelete, ApiError } from '../api.js';
import ConfirmDialog from './ConfirmDialog.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

const tokens = ref([]);
const canCreate = ref(false);

const loading = ref(true);
const loadError = ref(false);
const error = ref(null);

// The create-form state.
const creating = ref(false);
const newName = ref('');
const newDescription = ref('');

async function load() {
    loading.value = true;
    loadError.value = false;
    try {
        const payload = await apiGet(`/api/projects/${props.slug}/tokens`);
        tokens.value = Array.isArray(payload.data) ? payload.data : [];
        canCreate.value = payload.meta?.can_create ?? false;
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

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
        const payload = await apiPost(`/api/projects/${props.slug}/tokens`, {
            name: newName.value,
            description: newDescription.value || null,
        });
        // Keep the plaintext on the new token's own row so it shows once inside
        // that card; a later reload drops it (the API returns it only here). The
        // new token is appended so it stays where it was created, at the bottom.
        const { plain_text_token, ...row } = payload.data;
        tokens.value = [...tokens.value, { ...row, plainText: plain_text_token, copied: false }];
        creating.value = false;
    } catch (e) {
        report(e);
    }
}

function formatDate(value) {
    return value ? new Date(value).toLocaleDateString() : '';
}

async function copy(token) {
    try {
        await navigator.clipboard.writeText(token.plainText);
        token.copied = true;
    } catch {
        // Clipboard unavailable (e.g. no permission) — the value stays on screen
        // so it can still be selected and copied by hand.
    }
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
        await apiDelete(`/api/projects/${props.slug}/tokens/${token.id}`);
        tokens.value = tokens.value.filter((t) => t.id !== token.id);
    } catch (e) {
        report(e);
    }
}
</script>

<template>
    <div class="project-tokens">
        <p v-if="loading" class="project-tokens__status">Loading tokens…</p>
        <p v-else-if="loadError" class="project-tokens__status project-tokens__status--error">
            Could not load tokens.
        </p>

        <template v-else>
            <p v-if="error" class="field__error">{{ error }}</p>

            <ul v-if="tokens.length" class="rows">
                <li v-for="t in tokens" :key="t.id" class="card">
                    <span class="row__title">{{ t.name }}</span>

                    <!-- Just created: show only the one-time secret + Done. The
                         normal details appear once Done is clicked. -->
                    <template v-if="t.plainText">
                        <span class="row__meta">Copy this token now — it won’t be shown again.</span>
                        <div class="project-tokens__secret-line">
                            <code class="project-tokens__secret">{{ t.plainText }}</code>
                            <button type="button" class="btn" @click="copy(t)">{{ t.copied ? 'Copied' : 'Copy' }}</button>
                        </div>
                        <div class="form__actions">
                            <button type="button" class="btn btn--primary" @click="t.plainText = null">Done</button>
                        </div>
                    </template>

                    <template v-else>
                        <span v-if="t.description" class="row__body">{{ t.description }}</span>
                        <span class="row__meta">
                            {{ t.owner?.name }} · created {{ formatDate(t.created_at) }} · last used {{ t.last_used_at ? formatDate(t.last_used_at) : 'never' }}
                        </span>
                        <div v-if="t.can?.revoke" class="form__actions">
                            <button type="button" class="btn btn--danger" @click="pendingRevoke = t">Revoke</button>
                        </div>
                    </template>
                </li>
            </ul>
            <p v-else class="project-tokens__empty">No agent tokens for this project yet.</p>

            <!-- Create control, members only. Bounded .card panel. -->
            <div v-if="canCreate" class="project-tokens__add">
                <button v-if="!creating" type="button" class="btn" @click="openCreate">Create token</button>

                <form v-else class="card project-tokens__create" @submit.prevent="create" @click.stop>
                    <p class="project-tokens__create-heading">Create agent token</p>

                    <label class="field">
                        <span class="field__label">Name</span>
                        <input class="field__input" name="name" aria-label="Token name" v-model="newName" required>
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

                    <div class="form__actions">
                        <button type="button" class="btn" @click="creating = false">Cancel</button>
                        <button type="submit" class="btn btn--primary">Create token</button>
                    </div>
                </form>
            </div>
        </template>

        <ConfirmDialog
            v-if="pendingRevoke"
            title="Revoke token"
            :message="`Revoke “${pendingRevoke.name}”? Any agent using it will lose access immediately. This cannot be undone.`"
            confirm-label="Revoke"
            @confirm="revoke"
            @cancel="pendingRevoke = null"
        />
    </div>
</template>

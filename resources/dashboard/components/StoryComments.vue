<script setup>
import { computed, onMounted, ref } from 'vue';
import { ApiError } from '../api.js';
import { useCommentsStore } from '../stores/comments.js';
import ConfirmDialog from './ConfirmDialog.vue';

// The comments panel on the story detail view: an add box, then the comments
// newest first. Each comment's `can` block decides whether this viewer gets the
// inline Edit (author only) and Delete (author, product-owner, admin) controls.
// Bodies are plain text — rendered escaped, with line breaks kept by .row__body.
const props = defineProps({
    slug: { type: String, required: true },
    storySlug: { type: String, required: true },
});

const MAX_LENGTH = 2000;

const commentsStore = useCommentsStore();
const bucket = computed(() => commentsStore.for(props.slug, props.storySlug));

const draft = ref('');
const adding = ref(false);
const addError = ref(null);

const editingId = ref(null);
const editDraft = ref('');
const editError = ref(null);
const saving = ref(false);

// The comment waiting on the delete confirmation, or null.
const pendingDelete = ref(null);
const deleteError = ref(null);

onMounted(() => commentsStore.load(props.slug, props.storySlug));

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '';
}

// Prefer the server's validation message; fall back to a generic one.
function messageFrom(e, fallback) {
    if (e instanceof ApiError && e.status === 422 && e.body?.errors?.body) {
        return e.body.errors.body[0];
    }
    return fallback;
}

async function add() {
    const body = draft.value.trim();
    if (!body || adding.value) {
        return;
    }
    adding.value = true;
    addError.value = null;
    try {
        await commentsStore.add(props.slug, props.storySlug, body);
        draft.value = '';
    } catch (e) {
        addError.value = messageFrom(e, 'Could not post the comment. Please try again.');
    } finally {
        adding.value = false;
    }
}

function startEdit(comment) {
    editingId.value = comment.id;
    editDraft.value = comment.body;
    editError.value = null;
}

function cancelEdit() {
    editingId.value = null;
    editError.value = null;
}

async function saveEdit() {
    const body = editDraft.value.trim();
    if (!body || saving.value) {
        return;
    }
    saving.value = true;
    editError.value = null;
    try {
        await commentsStore.edit(props.slug, props.storySlug, editingId.value, body);
        editingId.value = null;
    } catch (e) {
        editError.value = messageFrom(e, 'Could not save the comment. Please try again.');
    } finally {
        saving.value = false;
    }
}

async function confirmDelete() {
    const comment = pendingDelete.value;
    pendingDelete.value = null;
    deleteError.value = null;
    try {
        await commentsStore.remove(props.slug, props.storySlug, comment.id);
    } catch {
        deleteError.value = 'Could not delete the comment. Please try again.';
    }
}
</script>

<template>
    <section class="card">
        <h2 class="project-detail__section-title">Comments</h2>

        <form class="form" @submit.prevent="add">
            <label class="field">
                <span class="field__label">Add a comment</span>
                <textarea
                    class="field__input"
                    name="body"
                    rows="3"
                    :maxlength="MAX_LENGTH"
                    v-model="draft"
                ></textarea>
                <span v-if="addError" class="field__error">{{ addError }}</span>
            </label>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="adding || !draft.trim()">Comment</button>
            </div>
        </form>

        <p v-if="deleteError" class="field__error">{{ deleteError }}</p>

        <!-- "Loading" until the first load settles, so the empty state never
             flashes before the fetch has even started. -->
        <p v-if="bucket.loading || (!bucket.loaded && !bucket.error)" class="row__meta">Loading comments…</p>
        <p v-else-if="bucket.error" class="field__error">Could not load comments.</p>
        <p v-else-if="bucket.items.length === 0" class="row__meta">No comments yet.</p>

        <ul v-else class="rows">
            <li v-for="comment in bucket.items" :key="comment.id" class="row row--stack">
                <span class="row__meta">
                    <strong>{{ comment.author?.name ?? 'Deleted user' }}</strong>
                    · {{ formatDate(comment.created_at) }}
                    <template v-if="comment.edited"> · edited</template>
                </span>

                <template v-if="editingId === comment.id">
                    <textarea
                        class="field__input"
                        rows="3"
                        :maxlength="MAX_LENGTH"
                        v-model="editDraft"
                        aria-label="Edit comment"
                    ></textarea>
                    <span v-if="editError" class="field__error">{{ editError }}</span>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                        <button
                            type="button"
                            class="btn btn--primary"
                            :disabled="saving || !editDraft.trim()"
                            @click="saveEdit"
                        >Save</button>
                    </div>
                </template>

                <template v-else>
                    <p class="row__body">{{ comment.body }}</p>
                    <div v-if="comment.can?.update || comment.can?.delete" class="form__actions">
                        <button
                            v-if="comment.can?.update"
                            type="button"
                            class="btn"
                            @click="startEdit(comment)"
                        >Edit</button>
                        <button
                            v-if="comment.can?.delete"
                            type="button"
                            class="btn btn--danger"
                            @click="pendingDelete = comment"
                        >Delete</button>
                    </div>
                </template>
            </li>
        </ul>

        <ConfirmDialog
            v-if="pendingDelete"
            title="Delete comment"
            message="This comment will be removed for everyone. This cannot be undone."
            confirm-label="Delete"
            @confirm="confirmDelete"
            @cancel="pendingDelete = null"
        />
    </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useCommentsStore } from '../stores/comments.js';
import { shortDate } from '../../../shared/dates.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';

// The comments panel on the story page: the comments oldest first, then the
// add box. Each comment's `can` block decides whether this viewer gets the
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

// The store keeps the API's newest-first order; the page reads oldest first,
// like a conversation, with the box at the bottom.
const conversation = computed(() => [...bucket.value.items].reverse());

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
        <h3 class="section-title">Comments · {{ bucket.items.length }}</h3>

        <p v-if="deleteError" class="field__error">{{ deleteError }}</p>

        <!-- "Loading" until the first load settles, so the empty state never
             flashes before the fetch has even started. -->
        <p v-if="bucket.loading || (!bucket.loaded && !bucket.error)" class="row__meta">Loading comments…</p>
        <p v-else-if="bucket.error" class="field__error">Could not load comments.</p>
        <p v-else-if="bucket.items.length === 0" class="row__meta">No comments yet.</p>

        <ul v-else class="rows">
            <li v-for="comment in conversation" :key="comment.id" class="row row--stack">
                <div class="title-row">
                    <span class="row__meta">
                        {{ comment.author?.name ?? 'Deleted user' }} · {{ shortDate(comment.created_at) }}
                        <template v-if="comment.edited"> · edited</template>
                    </span>
                    <div v-if="editingId !== comment.id && (comment.can?.update || comment.can?.delete)" class="segmented">
                        <IconButton v-if="comment.can?.update" icon="edit" label="Edit comment" @click="startEdit(comment)" />
                        <IconButton v-if="comment.can?.delete" icon="delete" label="Delete comment" @click="pendingDelete = comment" />
                    </div>
                </div>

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
                <p v-else class="row__body">{{ comment.body }}</p>
            </li>
        </ul>

        <!-- The box sits under the conversation it adds to. -->
        <form class="form" @submit.prevent="add">
            <textarea
                class="field__input"
                name="body"
                rows="3"
                placeholder="Add a comment"
                aria-label="Add a comment"
                :maxlength="MAX_LENGTH"
                v-model="draft"
            ></textarea>
            <span v-if="addError" class="field__error">{{ addError }}</span>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="adding || !draft.trim()">Comment</button>
            </div>
        </form>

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

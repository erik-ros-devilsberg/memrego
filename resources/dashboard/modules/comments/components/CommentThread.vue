<script setup>
import { computed, onMounted, reactive, watch } from 'vue';
import { refusalText } from '../../../shared/refusal.js';
import { useCommentsStore } from '../stores/comments.js';
import { useProjectsStore } from '../../projects/stores/projects.js';
import { shortDate } from '../../../shared/dates.js';
import { writtenBy } from '../../../shared/text.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';

// A comment thread: on the story page's Comments tab (the tab shows the count),
// in the request detail, and on the Comments tab of a sprint, a roadmap, a
// milestone and a work package. The comments oldest first, then the add box. Each comment's `can`
// block decides whether this viewer gets the inline Edit and Delete controls.
// Bodies are plain text — rendered escaped, with line breaks kept by .row__body.
const props = defineProps({
    slug: { type: String, required: true },
    // Whose thread: 'story' or 'sprint' (by slug), 'request', 'roadmap' or 'milestone' (by id),
    // or 'work_package' (by "<sprint slug>/<id>").
    type: { type: String, required: true },
    owner: { type: [String, Number], required: true },
    // The owner's updated_at, as its store holds it.
    version: { type: String, default: undefined },
    // Whether this viewer may add one; by default, where the project takes comments
    // (not once archived).
    canComment: { type: Boolean, default: undefined },
});

const MAX_LENGTH = 2000;

const commentsStore = useCommentsStore();
const projectsStore = useProjectsStore();

const takesComments = computed(() => props.canComment ?? projectsStore.find(props.slug)?.can?.comment === true);

// The panel's own state: the comment being written, the one being edited, the
// one waiting on the delete confirmation, and how the last action went.
const state = reactive({
    draft: '',
    adding: false,
    addError: null,
    editingId: null,
    editDraft: '',
    editError: null,
    saving: false,
    pendingDelete: null,
    deleteError: null,
});

onMounted(() => commentsStore.load(props.slug, props.type, props.owner));

// Every comment write changes the owner (its row is notified): when the owner
// moves to a version this tab's own write did not return, someone else added,
// edited or deleted a comment, and the comments are fetched again.
watch(() => props.version, (v) => {
    if (v !== undefined && commentsStore.loaded && v !== commentsStore.version) {
        commentsStore.load(props.slug, props.type, props.owner, { reload: true });
    }
});

// The store keeps the API's newest-first order; the page reads oldest first,
// like a conversation, with the box at the bottom.
const conversation = computed(() => [...commentsStore.items].reverse());

async function add() {
    const body = state.draft.trim();
    if (!body || state.adding) {
        return;
    }
    state.adding = true;
    state.addError = null;
    try {
        await commentsStore.add(body);
        state.draft = '';
    } catch (e) {
        state.addError = refusalText(e, 'Could not post the comment. Please try again.');
    } finally {
        state.adding = false;
    }
}

function startEdit(comment) {
    state.editingId = comment.id;
    state.editDraft = comment.body;
    state.editError = null;
}

function cancelEdit() {
    state.editingId = null;
    state.editError = null;
}

async function saveEdit() {
    const body = state.editDraft.trim();
    if (!body || state.saving) {
        return;
    }
    state.saving = true;
    state.editError = null;
    try {
        await commentsStore.edit(state.editingId, body);
        state.editingId = null;
    } catch (e) {
        state.editError = refusalText(e, 'Could not save the comment. Please try again.');
    } finally {
        state.saving = false;
    }
}

async function confirmDelete() {
    const comment = state.pendingDelete;
    state.pendingDelete = null;
    state.deleteError = null;
    try {
        await commentsStore.remove(comment.id);
    } catch {
        state.deleteError = 'Could not delete the comment. Please try again.';
    }
}
</script>

<template>
    <section class="card">
        <p v-if="state.deleteError" class="field__error">{{ state.deleteError }}</p>

        <!-- "Loading" until the first load settles, so the empty state never
             flashes before the fetch has even started. -->
        <p v-if="commentsStore.loading || (!commentsStore.loaded && !commentsStore.error)" class="row__meta">Loading comments…</p>
        <p v-else-if="commentsStore.error" class="field__error">Could not load comments.</p>
        <p v-else-if="commentsStore.items.length === 0" class="row__meta">No comments yet.</p>

        <ul v-else class="rows">
            <li v-for="comment in conversation" :key="comment.id" class="row row--stack">
                <div class="title-row">
                    <span class="row__meta">
                        {{ writtenBy(comment) }} · {{ shortDate(comment.created_at) }}
                        <span v-if="comment.edited" data-edited> · edited</span>
                    </span>
                    <div v-if="state.editingId !== comment.id && (comment.can?.update || comment.can?.delete)" class="segmented">
                        <IconButton v-if="comment.can?.update" icon="edit" label="Edit comment" data-action="edit-comment" @click="startEdit(comment)" />
                        <IconButton v-if="comment.can?.delete" icon="delete" label="Delete comment" data-action="delete-comment" @click="state.pendingDelete = comment" />
                    </div>
                </div>

                <template v-if="state.editingId === comment.id">
                    <textarea
                        class="field__input"
                        rows="3"
                        :maxlength="MAX_LENGTH"
                        v-model="state.editDraft"
                        aria-label="Edit comment"
                    ></textarea>
                    <span v-if="state.editError" class="field__error">{{ state.editError }}</span>
                    <div class="form__actions">
                        <button type="button" class="btn" data-action="cancel" @click="cancelEdit">Cancel</button>
                        <button
                            type="button"
                            class="btn btn--primary"
                            :disabled="state.saving || !state.editDraft.trim()"
                            @click="saveEdit"
                            data-action="save"
                        >Save</button>
                    </div>
                </template>
                <p v-else class="row__body">{{ comment.body }}</p>
            </li>
        </ul>

        <!-- The box sits under the conversation it adds to. -->
        <form v-if="takesComments" class="form" @submit.prevent="add">
            <textarea
                class="field__input"
                name="body"
                rows="3"
                placeholder="Add a comment"
                aria-label="Add a comment"
                :maxlength="MAX_LENGTH"
                v-model="state.draft"
            ></textarea>
            <span v-if="state.addError" class="field__error">{{ state.addError }}</span>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="state.adding || !state.draft.trim()" data-action="comment">Comment</button>
            </div>
        </form>

        <ConfirmDialog
            v-if="state.pendingDelete"
            title="Delete comment"
            message="This comment will be removed for everyone. This cannot be undone."
            confirm-label="Delete"
            @confirm="confirmDelete"
            @cancel="state.pendingDelete = null"
        />
    </section>
</template>

<script setup>
import { onMounted, reactive, watch } from 'vue';
import { useWorkPackageCommentsStore } from '../stores/workPackageComments.js';
import { shortDate } from '../../../shared/dates.js';
import { DELETED_USER } from '../../../shared/text.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';

// A work package's comments, in its dialog: oldest first, delete (as each
// comment's `can` allows, behind ConfirmDialog) and the add box at the bottom
// (`can.comment`). Backed by the work package comments store; it loads them
// again when the work package's `comment_count` moves (someone else commented).
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
    workPackage: { type: Object, required: true },
});

const MAX_LENGTH = 2000;

const store = useWorkPackageCommentsStore();

const load = () => store.load(props.slug, props.sprintSlug, props.workPackage.id);
onMounted(load);
watch(() => props.workPackage.comment_count, (count) => {
    if (store.loaded && count !== store.items.length) load();
});

const state = reactive({ draft: '', adding: false, addError: null, pendingDelete: null, deleteError: null });

async function add() {
    state.adding = true;
    state.addError = null;
    try {
        await store.add(state.draft.trim());
        state.draft = '';
    } catch (e) {
        state.addError = e?.body?.errors?.body?.[0] ?? 'Could not add the comment. Please try again.';
    } finally {
        state.adding = false;
    }
}

async function confirmDelete() {
    const comment = state.pendingDelete;
    state.pendingDelete = null;
    state.deleteError = null;
    try {
        await store.remove(comment.id);
    } catch {
        state.deleteError = 'Could not delete the comment. Please try again.';
    }
}
</script>

<template>
    <section class="stack stack--tight" aria-label="Comments">
        <p v-if="state.deleteError" class="field__error" role="alert">{{ state.deleteError }}</p>
        <p v-if="store.loading" class="row__meta">Loading comments…</p>
        <p v-else-if="store.error" class="field__error">Could not load comments.</p>
        <p v-else-if="store.items.length === 0" class="row__meta">No comments yet.</p>

        <ul v-else class="rows">
            <li v-for="comment in store.items" :key="comment.id" class="row row--stack">
                <div class="title-row">
                    <span class="row__meta">{{ comment.author?.name ?? DELETED_USER }} · {{ shortDate(comment.created_at) }}</span>
                    <IconButton v-if="comment.can?.delete" icon="delete" label="Delete comment" @click="state.pendingDelete = comment" />
                </div>
                <p class="row__body">{{ comment.body }}</p>
            </li>
        </ul>

        <form v-if="workPackage.can?.comment" class="form" @submit.prevent="add">
            <textarea
                v-model="state.draft"
                class="field__input"
                name="body"
                rows="3"
                placeholder="Add a comment"
                aria-label="Add a comment"
                :maxlength="MAX_LENGTH"
            ></textarea>
            <span v-if="state.addError" class="field__error">{{ state.addError }}</span>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="state.adding || !state.draft.trim()">Comment</button>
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

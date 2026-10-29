<script setup>
import { reactive } from 'vue';
import { useCommentsStore } from '../../comments/stores/comments.js';
import { useStoriesStore } from '../stores/stories.js';

// Archive a story, with an optional reason. Archiving is reversible (Restore),
// so this is a plain modal rather than a ConfirmDialog. The reason is kept as a
// comment on the story ("Archived: ..."), where the conversation about it lives.
const props = defineProps({
    story: { type: Object, required: true },
});

const storiesStore = useStoriesStore();
const commentsStore = useCommentsStore();

// The dialog's draft: the reason being typed and how the last try went.
const state = reactive({ reason: '', busy: false, failed: false });

async function archive() {
    state.busy = true;
    state.failed = false;
    try {
        await storiesStore.archive(props.story.slug);
        const why = state.reason.trim();
        if (why) {
            await commentsStore.load(storiesStore.project, 'story', props.story.slug);
            await commentsStore.add(`Archived: ${why}`);
        }
        storiesStore.show(null);
    } catch {
        state.failed = true;
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="storiesStore.show(null)">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Archive story">
            <button type="button" class="modal__close" aria-label="Close" @click="storiesStore.show(null)">&times;</button>
            <h3 class="modal__heading">Archive story</h3>
            <p class="modal__message">It leaves the backlog and its requests stay linked. You can bring it back later.</p>
            <label class="field">
                <span class="field__label">Reason (optional)</span>
                <textarea v-model="state.reason" class="field__input" rows="2" maxlength="1900" placeholder="e.g. Superseded by story 62"></textarea>
            </label>
            <p v-if="state.failed" class="field__error" role="alert">Could not archive the story. Please try again.</p>
            <div class="form__actions">
                <button type="button" class="btn" @click="storiesStore.show(null)">Cancel</button>
                <button type="button" class="btn btn--primary" :disabled="state.busy" @click="archive">Archive</button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { reactive } from 'vue';
import { useCommentsStore } from '../../comments/stores/comments.js';
import { useStoriesStore } from '../stores/stories.js';
import PopUp from '../../../shared/components/PopUp.vue';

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
    <PopUp title="Archive story" @close="storiesStore.show(null)">
        <p class="modal__message">It leaves the backlog and its requests stay linked. You can bring it back later.</p>
        <label class="field">
            <span class="field__label">Reason (optional)</span>
            <textarea v-model="state.reason" name="reason" class="field__input" rows="2" maxlength="1900" placeholder="e.g. Superseded by story 62"></textarea>
        </label>
        <p v-if="state.failed" class="field__error" role="alert">Could not archive the story. Please try again.</p>
        <div class="form__actions">
            <button type="button" class="btn" data-action="cancel" @click="storiesStore.show(null)">Cancel</button>
            <button type="button" class="btn btn--primary" :disabled="state.busy" data-action="archive" @click="archive">Archive</button>
        </div>
    </PopUp>
</template>

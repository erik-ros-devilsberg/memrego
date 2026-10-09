<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue';
import StoryAccept from './StoryAccept.vue';

// Signing off (closing) a sprint: every story not accepted goes back to the
// backlog, and work packages stay with the closed sprint. This dialog shows
// what goes back, offers Accept on each ready one so a finished story is never
// sent back by accident, and asks to confirm.
const props = defineProps({
    slug: { type: String, required: true },
    sprint: { type: Object, required: true },
    // Stories whose work packages are all done (storyStatus.js isReady).
    readySlugs: { type: Array, default: () => [] },
    definitionOfDone: { type: Array, default: () => [] },
    busy: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const emit = defineEmits(['confirm', 'cancel', 'accepted']);

const returning = computed(() => (props.sprint.stories ?? []).filter((s) => s.status !== 'done'));
const isReady = (story) => props.readySlugs.includes(story.slug);
const anyReady = computed(() => returning.value.some(isReady));

function onKey(e) {
    if (e.key === 'Escape') {
        emit('cancel');
    }
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <div class="modal-overlay" @click.self="emit('cancel')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Sign off sprint">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('cancel')">&times;</button>
            <h3 class="modal__heading">Sign off {{ sprint.name }}</h3>

            <template v-if="returning.length">
                <p class="modal__message">
                    These stories are not accepted. They go back to the backlog to be planned again.
                    <template v-if="anyReady">Accept the ready ones first to keep them.</template>
                </p>
                <ul class="rows rows--plain">
                    <li v-for="s in returning" :key="s.slug" class="row">
                        <span class="row__title">{{ s.title }}</span>
                        <StoryAccept
                            v-if="isReady(s)"
                            :slug="slug"
                            :story="s"
                            :definition-of-done="definitionOfDone"
                            @accepted="emit('accepted', $event)"
                        />
                    </li>
                </ul>
            </template>
            <p v-else class="modal__message">Every story is accepted.</p>

            <p v-if="error" class="field__error" role="alert">{{ error }}</p>

            <div class="form__actions">
                <button type="button" class="btn" @click="emit('cancel')">Keep open</button>
                <button type="button" class="btn btn--primary" :disabled="busy" @click="emit('confirm')">Sign off</button>
            </div>
        </div>
    </div>
</template>

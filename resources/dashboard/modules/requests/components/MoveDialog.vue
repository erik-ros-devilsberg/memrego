<script setup>
import { computed, reactive } from 'vue';
import { useSubmissionsStore } from '../stores/submissions.js';
import { useProjectsStore } from '../../projects/stores/projects.js';

// Move a request filed in the wrong project to the right one: the target is
// one of the viewer's other active projects (the API refuses the rest). The
// request leaves this project's list; the move is undone by moving it back.
const props = defineProps({
    slug: { type: String, required: true },
    submission: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const submissionsStore = useSubmissionsStore();
const projectsStore = useProjectsStore();

const targets = computed(() => projectsStore.active.filter((p) => p.slug !== props.slug));

// The draft: the picked target, and how the last try went.
const state = reactive({ target: targets.value[0]?.slug ?? '', busy: false, failed: false });

async function move() {
    state.busy = true;
    state.failed = false;
    try {
        await submissionsStore.move(props.submission.id, state.target);
        emit('close');
    } catch {
        state.failed = true;
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Move request">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">Move request</h3>
            <p v-if="targets.length" class="modal__message">
                It leaves this project and arrives in the one you pick, as it is. Move it back the same way.
            </p>
            <p v-else class="modal__message">You are a member of no other project to move it to.</p>
            <label v-if="targets.length" class="field">
                <span class="field__label">Project</span>
                <select v-model="state.target" class="field__select" name="project">
                    <option v-for="project in targets" :key="project.id" :value="project.slug">{{ project.name }}</option>
                </select>
            </label>
            <p v-if="state.failed" class="field__error" role="alert">Could not move the request. Please try again.</p>
            <div class="form__actions">
                <button type="button" class="btn" @click="emit('close')">Cancel</button>
                <button v-if="targets.length" type="button" class="btn btn--primary" :disabled="state.busy" @click="move">Move</button>
            </div>
        </div>
    </div>
</template>

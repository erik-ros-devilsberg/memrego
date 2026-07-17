<script setup>
import { reactive, ref } from 'vue';
import { apiPatch, ApiError } from '../api.js';

const props = defineProps({
    // The full project resource — carries goals, priorities, and can.update.
    project: { type: Object, required: true },
});

const emit = defineEmits(['saved', 'close']);

// A product owner edits; everyone else sees the prose read-only.
const canEdit = props.project.can?.update === true;

const form = reactive({
    goals: props.project.goals ?? '',
    priorities: props.project.priorities ?? '',
});

const submitting = ref(false);
const formError = ref(null);

async function submit() {
    submitting.value = true;
    formError.value = null;
    try {
        const payload = await apiPatch(`/api/projects/${props.project.slug}`, {
            goals: form.goals,
            priorities: form.priorities,
        });
        emit('saved', payload.data);
        emit('close');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            formError.value = Object.values(e.body.errors)[0]?.[0] ?? 'Could not save.';
        } else {
            formError.value = 'Could not save goals and priorities. Please try again.';
        }
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Goals and priorities">
            <h3 class="modal__heading">Goals &amp; priorities</h3>

            <!-- Editable for a product owner. -->
            <form v-if="canEdit" class="form" @submit.prevent="submit">
                <p v-if="formError" class="field__error">{{ formError }}</p>

                <label class="field">
                    <span class="field__label">Goals</span>
                    <textarea class="field__input" name="goals" v-model="form.goals" rows="5"></textarea>
                </label>

                <label class="field">
                    <span class="field__label">Priorities</span>
                    <textarea class="field__input" name="priorities" v-model="form.priorities" rows="5"></textarea>
                </label>

                <div class="form__actions">
                    <button type="button" class="btn" @click="emit('close')">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="submitting">Save</button>
                </div>
            </form>

            <!-- Read-only for everyone else. -->
            <div v-else class="form">
                <div class="field">
                    <span class="field__label">Goals</span>
                    <p class="field__preview">{{ project.goals || 'None yet.' }}</p>
                </div>
                <div class="field">
                    <span class="field__label">Priorities</span>
                    <p class="field__preview">{{ project.priorities || 'None yet.' }}</p>
                </div>
                <div class="form__actions">
                    <button type="button" class="btn" @click="emit('close')">Close</button>
                </div>
            </div>
        </div>
    </div>
</template>

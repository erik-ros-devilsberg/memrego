<script setup>
import { reactive } from 'vue';
import { saveError } from '../text.js';

// The form for a new agent token on the account page: the owner names the agent
// and picks the projects it is for. `create` does the write; a refusal shows
// here and keeps the form open.
const props = defineProps({
    create: { type: Function, required: true }, // (body) => Promise
    projects: { type: Array, required: true },
});
const emit = defineEmits(['close']);

const state = reactive({ name: '', description: '', password: '', projects: [], busy: false, error: null });

async function submit() {
    if (!state.name || !state.password || state.busy) {
        return;
    }
    if (!state.projects.length) {
        state.error = 'Choose at least one project.';
        return;
    }
    state.busy = true;
    state.error = null;
    try {
        await props.create({
            name: state.name,
            description: state.description || null,
            password: state.password,
            projects: state.projects,
        });
        emit('close');
    } catch (e) {
        state.error = saveError(e);
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="New agent token">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">New agent token</h3>
            <p class="modal__message">The agent's name is how the agent shows up in chat and comments, next to yours.</p>
            <form class="form" @submit.prevent="submit">
                <label class="field">
                    <span class="field__label">Agent name</span>
                    <input v-model="state.name" class="field__input" name="name" aria-label="Agent name" placeholder="e.g. Builder" maxlength="255" required>
                </label>
                <label class="field">
                    <span class="field__label">Description (optional)</span>
                    <textarea v-model="state.description" class="field__input" name="description" aria-label="Token description" rows="2"></textarea>
                </label>
                <fieldset class="checklist">
                    <legend class="field__label">Projects</legend>
                    <label v-for="project in projects" :key="project.slug" class="checklist__item">
                        <input v-model="state.projects" type="checkbox" name="projects" :value="project.slug">
                        {{ project.name }}
                    </label>
                </fieldset>
                <label class="field">
                    <span class="field__label">Your password</span>
                    <input v-model="state.password" class="field__input" type="password" name="password" aria-label="Current password" autocomplete="current-password" required>
                </label>
                <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                <div class="form__actions">
                    <button type="button" class="btn" @click="emit('close')">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="state.busy">Create</button>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { reactive } from 'vue';
import { useProjectsStore } from '../../projects/stores/projects.js';

// The project's Definition of Done: one checklist for the whole team that every
// story must meet before the product owner accepts it. A product owner edits
// it here; everyone else reads it. The draft is the editor's own: a pushed
// change to the row shows in the read-only view at once and does not touch
// what is being typed.
const props = defineProps({
    project: { type: Object, required: true },
});

const projectsStore = useProjectsStore();

const state = reactive({ items: [...(props.project.definition_of_done ?? [])], saving: false, saved: false, error: null });

function add() {
    state.items.push('');
}

function remove(index) {
    state.items.splice(index, 1);
}

async function save() {
    state.saving = true;
    state.saved = false;
    state.error = null;
    try {
        const kept = state.items.map((i) => i.trim()).filter(Boolean);
        const updated = await projectsStore.saveDefinitionOfDone(props.project.slug, kept);
        state.items = [...(updated.definition_of_done ?? kept)];
        state.saved = true;
    } catch {
        state.error = 'Could not save the Definition of Done. Please try again.';
    } finally {
        state.saving = false;
    }
}
</script>

<template>
    <div class="definition-of-done">
        <p class="row__meta">
            Every story must meet these before the product owner accepts it. Stories keep their own acceptance criteria.
        </p>

        <form v-if="project.can?.update" class="form" @submit.prevent="save">
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>

            <fieldset class="checklist">
                <legend class="field__label">Definition of Done</legend>
                <div v-for="(item, index) in state.items" :key="index" class="checklist__item">
                    <input
                        v-model="state.items[index]"
                        type="text"
                        name="dod-item"
                        class="checklist__text field__input"
                        :aria-label="`Item ${index + 1}`"
                    />
                    <button type="button" class="btn btn--danger" @click="remove(index)">Remove</button>
                </div>
                <button type="button" class="btn checklist__add" @click="add">Add item</button>
            </fieldset>

            <div class="form__actions">
                <p v-if="state.saved" class="form__saved" role="status">Saved.</p>
                <button type="submit" class="btn btn--primary" :disabled="state.saving">Save</button>
            </div>
        </form>

        <!-- Read-only, the project row itself: a pushed change shows at once. -->
        <template v-else>
            <ul v-if="project.definition_of_done?.length" class="rows rows--plain">
                <li v-for="(item, index) in project.definition_of_done" :key="index" class="row">{{ item }}</li>
            </ul>
            <p v-else class="row__meta">No Definition of Done yet.</p>
        </template>
    </div>
</template>

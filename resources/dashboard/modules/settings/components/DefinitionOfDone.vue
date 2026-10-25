<script setup>
import { ref } from 'vue';
import { useProjectsStore } from '../../projects/stores/projects.js';

// The project's Definition of Done: one checklist for the whole team that every
// story must meet before the product owner accepts it. A product owner edits
// it here; everyone else reads it.
const props = defineProps({
    project: { type: Object, required: true },
});

const projectsStore = useProjectsStore();

const items = ref([...(props.project.definition_of_done ?? [])]);
const saving = ref(false);
const saved = ref(false);
const error = ref(null);

function add() {
    items.value.push('');
}

function remove(index) {
    items.value.splice(index, 1);
}

async function save() {
    saving.value = true;
    saved.value = false;
    error.value = null;
    try {
        const kept = items.value.map((i) => i.trim()).filter(Boolean);
        const updated = await projectsStore.saveDefinitionOfDone(props.project.slug, kept);
        items.value = [...(updated.definition_of_done ?? kept)];
        saved.value = true;
    } catch {
        error.value = 'Could not save the Definition of Done. Please try again.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="definition-of-done">
        <p class="row__meta">
            Every story must meet these before the product owner accepts it. Stories keep their own acceptance criteria.
        </p>

        <form v-if="project.can?.update" class="form" @submit.prevent="save">
            <p v-if="error" class="field__error" role="alert">{{ error }}</p>

            <fieldset class="checklist">
                <legend class="field__label">Definition of Done</legend>
                <div v-for="(item, index) in items" :key="index" class="checklist__item">
                    <input
                        v-model="items[index]"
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
                <p v-if="saved" class="form__saved" role="status">Saved.</p>
                <button type="submit" class="btn btn--primary" :disabled="saving">Save</button>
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

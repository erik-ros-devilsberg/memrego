<script setup>
import { reactive } from 'vue';
import ListEditor from '../../../shared/components/ListEditor.vue';
import { keptItems } from '../../../shared/text.js';
import { useProjectsStore } from '../../projects/stores/projects.js';

// The project's Definition of Done: one checklist the whole Scrum Team owns,
// which every story must meet before the product owner accepts it. Product
// owners and developers edit it here (`can.edit_definition_of_done`);
// stakeholders read it. The draft is the editor's own: a pushed
// change to the row shows in the read-only view at once and does not touch
// what is being typed.
const props = defineProps({
    project: { type: Object, required: true },
});

const projectsStore = useProjectsStore();

const state = reactive({ items: [...(props.project.definition_of_done ?? [])], saving: false, saved: false, error: null });

async function save() {
    state.saving = true;
    state.saved = false;
    state.error = null;
    try {
        const kept = keptItems(state.items);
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

        <form v-if="project.can?.edit_definition_of_done" class="form" @submit.prevent="save">
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>

            <ListEditor v-model="state.items" legend="Definition of Done" name="dod-item" />

            <div class="form__actions">
                <p v-if="state.saved" class="form__saved" role="status">Saved.</p>
                <button type="submit" class="btn btn--primary" :disabled="state.saving" data-action="save">Save</button>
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

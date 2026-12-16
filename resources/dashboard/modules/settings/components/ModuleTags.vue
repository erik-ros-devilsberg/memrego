<script setup>
import { reactive } from 'vue';
import { useProjectsStore } from '../../projects/stores/projects.js';

// The project's module tags: the names a work package can carry, so people and
// agents working in parallel see who works where. A product owner edits the
// list here; everyone else reads it. A tag removed here stays on the work
// packages that carry it until they are edited.
const props = defineProps({
    project: { type: Object, required: true },
});

const projectsStore = useProjectsStore();

const state = reactive({ items: [...(props.project.module_tags ?? [])], saving: false, saved: false, error: null });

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
        const kept = [...new Set(state.items.map((i) => i.trim()).filter(Boolean))];
        const updated = await projectsStore.saveModuleTags(props.project.slug, kept);
        state.items = [...(updated.module_tags ?? kept)];
        state.saved = true;
    } catch {
        state.error = 'Could not save the module tags. Please try again.';
    } finally {
        state.saving = false;
    }
}
</script>

<template>
    <div>
        <p class="row__meta">
            Tag each work package with the module it touches, so work in parallel does not collide.
        </p>

        <form v-if="project.can?.update" class="form" @submit.prevent="save">
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>

            <fieldset class="checklist">
                <legend class="field__label">Module tags</legend>
                <div v-for="(item, index) in state.items" :key="index" class="checklist__item">
                    <input
                        v-model="state.items[index]"
                        type="text"
                        name="module-tag"
                        class="checklist__text field__input"
                        maxlength="100"
                        :aria-label="`Tag ${index + 1}`"
                    />
                    <button type="button" class="btn btn--danger" data-action="remove" @click="remove(index)">Remove</button>
                </div>
                <button type="button" class="btn checklist__add" data-action="add-tag" @click="add">Add tag</button>
            </fieldset>

            <div class="form__actions">
                <p v-if="state.saved" class="form__saved" role="status">Saved.</p>
                <button type="submit" class="btn btn--primary" :disabled="state.saving" data-action="save">Save</button>
            </div>
        </form>

        <!-- Read-only, the project row itself: a pushed change shows at once. -->
        <template v-else>
            <ul v-if="project.module_tags?.length" class="rows rows--plain">
                <li v-for="(item, index) in project.module_tags" :key="index" class="row">{{ item }}</li>
            </ul>
            <p v-else class="row__meta">No module tags yet.</p>
        </template>
    </div>
</template>

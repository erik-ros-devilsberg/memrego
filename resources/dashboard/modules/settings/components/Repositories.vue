<script setup>
import { computed, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';
import { useProjectsStore } from '../../projects/stores/projects.js';

// The project's repositories: a project may run several, and each work package
// names the one it is built in. A product owner writes them here; everyone else
// reads them. The server refuses to remove one that still has work packages.
const props = defineProps({
    project: { type: Object, required: true },
});

const projectsStore = useProjectsStore();

const repositories = computed(() => props.project.repositories ?? []);
const canEdit = computed(() => props.project.can?.update === true);

// The component's own state: the open form (`editing` is the repository, or
// null for a new one, while `open`), and the one waiting for confirmation.
const state = reactive({
    open: false,
    editing: null,
    form: { name: '', url: '', default_branch: '' },
    saving: false,
    formError: null,
    removing: null,
    error: null,
});

const failure = (e, fallback) => (e instanceof ApiError && e.body?.errors
    ? [Object.values(e.body.errors)[0]].flat()[0]
    : fallback);

function openForm(repository = null) {
    state.editing = repository;
    state.form = {
        name: repository?.name ?? '',
        url: repository?.url ?? '',
        default_branch: repository?.default_branch ?? 'main',
    };
    state.formError = null;
    state.error = null;
    state.open = true;
}

async function save() {
    state.saving = true;
    state.formError = null;
    try {
        if (state.editing) {
            await projectsStore.updateRepository(props.project.slug, state.editing.id, { ...state.form });
        } else {
            await projectsStore.addRepository(props.project.slug, { ...state.form });
        }
        state.open = false;
    } catch (e) {
        state.formError = failure(e, 'Could not save the repository. Please try again.');
    } finally {
        state.saving = false;
    }
}

async function confirmRemove() {
    const repository = state.removing;
    state.removing = null;
    state.error = null;
    try {
        await projectsStore.removeRepository(props.project.slug, repository.id);
    } catch (e) {
        state.error = failure(e, 'Could not remove the repository. Please try again.');
    }
}
</script>

<template>
    <div class="stack">
        <p class="row__meta">The repositories this project's work is built in. Each work package names one.</p>

        <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
        <p v-if="!repositories.length" class="row__meta">No repositories yet.</p>

        <ul v-else class="rows">
            <li v-for="repository in repositories" :key="repository.id" class="row" :data-repository="repository.name">
                <span class="row__main">
                    <span class="row__title">{{ repository.name }}</span>
                    <span class="row__meta">{{ repository.url }} · {{ repository.default_branch }}</span>
                </span>
                <div v-if="canEdit" class="row__end">
                    <IconButton icon="edit" :label="`Edit ${repository.name}`" @click="openForm(repository)" />
                    <IconButton icon="delete" :label="`Remove ${repository.name}`" @click="state.removing = repository" />
                </div>
            </li>
        </ul>

        <div v-if="canEdit" class="action-group">
            <button type="button" class="btn btn--primary" @click="openForm()">Add repository</button>
        </div>

        <div v-if="state.open" class="modal-overlay" @click.self="state.open = false">
            <div class="modal" role="dialog" aria-modal="true" aria-label="Repository">
                <button type="button" class="modal__close" aria-label="Close" @click="state.open = false">&times;</button>
                <h3 class="modal__heading">{{ state.editing ? 'Edit repository' : 'Add repository' }}</h3>
                <form class="form" @submit.prevent="save">
                    <p v-if="state.formError" class="field__error" role="alert">{{ state.formError }}</p>
                    <label class="field">
                        <span class="field__label">Name</span>
                        <input v-model="state.form.name" class="field__input" name="name" maxlength="100" required>
                    </label>
                    <label class="field">
                        <span class="field__label">Remote URL</span>
                        <input v-model="state.form.url" class="field__input" name="url" maxlength="255" required>
                    </label>
                    <label class="field">
                        <span class="field__label">Default branch</span>
                        <input v-model="state.form.default_branch" class="field__input" name="default_branch" maxlength="255" required>
                    </label>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="state.open = false">Cancel</button>
                        <button type="submit" class="btn btn--primary" :disabled="state.saving">Save</button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmDialog
            v-if="state.removing"
            title="Remove repository"
            :message="`Remove ${state.removing.name} from this project?`"
            confirm-label="Remove"
            @confirm="confirmRemove"
            @cancel="state.removing = null"
        />
    </div>
</template>

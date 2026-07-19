<script setup>
import { computed, reactive, ref } from 'vue';
import { apiPost, apiPatch, ApiError } from '../api.js';
import ProjectMembers from './ProjectMembers.vue';
import ProjectTokens from './ProjectTokens.vue';

const props = defineProps({
    // The project to edit, or null to create a new one.
    project: { type: Object, default: null },
});

const emit = defineEmits(['created', 'saved', 'close']);

// No project means we are creating one; the slug is editable and there are no
// per-project tabs yet (authorisation/tokens need a project to hang off).
const isCreate = computed(() => props.project === null);

// In create mode anyone who can see the button may fill the form; in edit mode
// only a product owner (can.update) edits, everyone else reads.
const canEdit = computed(() => isCreate.value || props.project?.can?.update === true);

// All three tabs are live.
const tabs = ['Project', 'Authorisation', 'Agent tokens'];
const enabledTabs = tabs;
const activeTab = ref('Project');

const form = reactive({
    slug: props.project?.slug ?? '',
    name: props.project?.name ?? '',
    description: props.project?.description ?? '',
    status: props.project?.status ?? 'active',
    repo_url: props.project?.repo_url ?? '',
    goals: props.project?.goals ?? '',
    priorities: props.project?.priorities ?? '',
    // Config is free-form JSON; edit it as text and parse on submit.
    config: props.project?.config ? JSON.stringify(props.project.config, null, 2) : '',
});

const submitting = ref(false);
const formError = ref(null);

// Parse the config textarea into an object. Empty means an empty object; bad
// JSON throws so submit can surface a field error rather than send garbage.
function parseConfig() {
    const raw = form.config.trim();
    if (raw === '') {
        return {};
    }
    const parsed = JSON.parse(raw);
    if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
        throw new Error('Config must be a JSON object.');
    }
    return parsed;
}

async function submit() {
    formError.value = null;

    let config;
    try {
        config = parseConfig();
    } catch {
        formError.value = 'Config must be valid JSON (an object).';
        return;
    }

    submitting.value = true;
    try {
        const body = {
            name: form.name,
            description: form.description,
            status: form.status,
            repo_url: form.repo_url,
            goals: form.goals,
            priorities: form.priorities,
            config,
        };

        if (isCreate.value) {
            // Slug is only ever set at creation; updates never carry it.
            const payload = await apiPost('/api/projects', { slug: form.slug, ...body });
            emit('created', payload.data);
        } else {
            const payload = await apiPatch(`/api/projects/${props.project.slug}`, body);
            emit('saved', payload.data);
        }
        emit('close');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            formError.value = Object.values(e.body.errors)[0]?.[0] ?? 'Could not save.';
        } else {
            formError.value = 'Could not save the project. Please try again.';
        }
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Project settings">
            <h3 class="modal__heading">{{ isCreate ? 'Add project' : project.name }}</h3>

            <!-- Tab bar only in edit mode; the Agent-tokens tab stays disabled
                 until its sprint lands. Create mode is a single-purpose form. -->
            <nav v-if="!isCreate" class="tabs" role="tablist">
                <button
                    v-for="tab in tabs"
                    :key="tab"
                    type="button"
                    role="tab"
                    class="tabs__tab"
                    :class="{ 'tabs__tab--active': activeTab === tab }"
                    :aria-selected="activeTab === tab"
                    :disabled="!enabledTabs.includes(tab)"
                    :title="enabledTabs.includes(tab) ? null : 'Coming soon'"
                    @click="activeTab = tab"
                >{{ tab }}</button>
            </nav>

            <!-- Authorisation tab: manage the project's members and their roles. -->
            <ProjectMembers
                v-if="!isCreate && activeTab === 'Authorisation'"
                :slug="project.slug"
            />

            <!-- Agent tokens tab: create, list, and revoke this project's tokens. -->
            <ProjectTokens
                v-if="!isCreate && activeTab === 'Agent tokens'"
                :slug="project.slug"
            />

            <!-- Editable Project tab. -->
            <form v-if="canEdit && activeTab === 'Project'" class="form" @submit.prevent="submit">
                <p v-if="formError" class="field__error">{{ formError }}</p>

                <label v-if="isCreate" class="field">
                    <span class="field__label">Slug</span>
                    <input class="field__input" name="slug" v-model="form.slug" required>
                </label>

                <label class="field">
                    <span class="field__label">Name</span>
                    <input class="field__input" name="name" v-model="form.name" required>
                </label>

                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea class="field__input" name="description" v-model="form.description" rows="2"></textarea>
                </label>

                <label class="field">
                    <span class="field__label">Status</span>
                    <select class="field__select" name="status" v-model="form.status">
                        <option value="active">active</option>
                        <option value="paused">paused</option>
                        <option value="archived">archived</option>
                    </select>
                </label>

                <label class="field">
                    <span class="field__label">Repo URL</span>
                    <input class="field__input" name="repo_url" v-model="form.repo_url" type="url">
                </label>

                <label class="field">
                    <span class="field__label">Goals</span>
                    <textarea class="field__input" name="goals" v-model="form.goals" rows="4"></textarea>
                </label>

                <label class="field">
                    <span class="field__label">Priorities</span>
                    <textarea class="field__input" name="priorities" v-model="form.priorities" rows="4"></textarea>
                </label>

                <label class="field">
                    <span class="field__label">Config (JSON)</span>
                    <textarea class="field__input" name="config" v-model="form.config" rows="3" spellcheck="false"></textarea>
                </label>

                <div class="form__actions">
                    <button type="button" class="btn" @click="emit('close')">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="submitting">
                        {{ isCreate ? 'Create' : 'Save' }}
                    </button>
                </div>
            </form>

            <!-- Read-only Project tab for a viewer who cannot update. -->
            <div v-else-if="!canEdit && activeTab === 'Project'" class="form">
                <div class="field">
                    <span class="field__label">Name</span>
                    <p class="field__preview">{{ project.name }}</p>
                </div>
                <div class="field">
                    <span class="field__label">Description</span>
                    <p class="field__preview">{{ project.description || 'None.' }}</p>
                </div>
                <div class="field">
                    <span class="field__label">Status</span>
                    <p class="field__preview">{{ project.status }}</p>
                </div>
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

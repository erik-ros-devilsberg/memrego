<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ApiError } from '../api.js';
import { useProjectsStore } from '../stores/projects.js';
import ProjectMembers from './ProjectMembers.vue';
import ProjectTokens from './ProjectTokens.vue';

const props = defineProps({
    // The project to edit, or null to create a new one.
    project: { type: Object, default: null },
});

const emit = defineEmits(['created', 'saved', 'close']);

const projectsStore = useProjectsStore();

// No project means we are creating one; the slug is editable and there are no
// per-project tabs yet (authorisation/tokens need a project to hang off).
const isCreate = computed(() => props.project === null);

// In create mode anyone who can see the button may fill the form; in edit mode
// only a product owner (can.update) edits, everyone else reads.
const canEdit = computed(() => isCreate.value || props.project?.can?.update === true);

// The selectable project statuses, in segmented-control order.
const statuses = ['active', 'paused', 'archived'];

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
    // Config is free-form JSON; edit it as text and parse on submit. An empty
    // config starts blank; PHP serialises an empty one as `[]`, not `{}`.
    config: props.project?.config && Object.keys(props.project.config).length
        ? JSON.stringify(props.project.config, null, 2)
        : '',
});

const submitting = ref(false);
const formError = ref(null);

// Turn a title into a URL-safe slug: lowercase, non-alphanumerics to hyphens,
// no leading/trailing or doubled hyphens.
function slugify(value) {
    return value
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

// Create mode: the slug auto-follows the name until the user edits it by hand,
// after which it is left alone.
const slugTouched = ref(false);

watch(
    () => form.name,
    (name) => {
        if (isCreate.value && !slugTouched.value) {
            form.slug = slugify(name);
        }
    },
);

// Edit mode: the slug is shown read-only behind an Edit button; opening the
// editor reveals the input, Cancel restores the original and hides it again.
const editingSlug = ref(false);

function editSlug() {
    editingSlug.value = true;
}

function cancelSlug() {
    form.slug = props.project.slug;
    editingSlug.value = false;
}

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
            const created = await projectsStore.create({ slug: form.slug, ...body });
            emit('created', created);
        } else {
            // On update the slug rides along only when the user actually changed
            // it, so an untouched edit never risks a uniqueness collision.
            if (form.slug !== props.project.slug) {
                body.slug = form.slug;
            }
            const updated = await projectsStore.update(props.project.slug, body);
            emit('saved', updated);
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
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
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

                <label class="field">
                    <span class="field__label">Name</span>
                    <input class="field__input" name="name" v-model="form.name" required>
                </label>

                <!-- Slug sits below the name: a free input at creation that
                     auto-follows the name until edited by hand. On an existing
                     project it is read-only text behind an Edit button; the input
                     is revealed on demand, Cancel restores it, and any change
                     saves with the form. -->
                <div class="field">
                    <span class="field__label">Slug</span>

                    <input
                        v-if="isCreate"
                        class="field__input"
                        name="slug"
                        v-model="form.slug"
                        required
                        @input="slugTouched = true"
                    >

                    <template v-else-if="editingSlug">
                        <input class="field__input" name="slug" v-model="form.slug" required>
                        <div class="form__actions">
                            <button type="button" class="btn" @click="cancelSlug">Cancel</button>
                        </div>
                    </template>

                    <div v-else class="field__readout">
                        <span name="slug-value">{{ form.slug }}</span>
                        <button type="button" class="btn" @click="editSlug">Edit</button>
                    </div>
                </div>

                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea class="field__input" name="description" v-model="form.description" rows="2"></textarea>
                </label>

                <!-- Status is a joined, single-select segmented control: the
                     active status is green, the rest grey. Picking one moves the
                     selection to it. -->
                <div class="field">
                    <span class="field__label">Status</span>
                    <div class="segmented" role="group" aria-label="Status">
                        <button
                            v-for="s in statuses"
                            :key="s"
                            type="button"
                            class="btn"
                            :class="{ 'btn--primary': form.status === s }"
                            :aria-pressed="form.status === s"
                            @click="form.status = s"
                        >{{ s }}</button>
                    </div>
                </div>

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

            <!-- Read-only Project tab for a viewer who cannot update. Values are
                 shown as plain text on the modal surface, not boxed fields. -->
            <div v-else-if="!canEdit && activeTab === 'Project'" class="form form--readonly">
                <div class="field">
                    <span class="field__label">Name</span>
                    <p class="field__preview">{{ project.name }}</p>
                </div>
                <div class="field">
                    <span class="field__label">Slug</span>
                    <p class="field__preview">{{ project.slug }}</p>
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

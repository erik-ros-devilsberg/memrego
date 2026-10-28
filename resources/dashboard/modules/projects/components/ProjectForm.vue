<script setup>
import { computed, reactive, watch } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useProjectsStore } from '../stores/projects.js';
import IconButton from '../../../shared/components/IconButton.vue';

// The project form, shared by the create modal and the Settings page.
const props = defineProps({
    // The project to edit, or null to create a new one.
    project: { type: Object, default: null },
});

const emit = defineEmits(['created', 'saved', 'cancel']);

const projectsStore = useProjectsStore();

// No project means we are creating one, and the slug is a free input.
const isCreate = computed(() => props.project === null);

// In create mode anyone who can see the form may fill it; in edit mode only a
// product owner (can.update) edits, everyone else reads.
const canEdit = computed(() => isCreate.value || props.project?.can?.update === true);

// The selectable project statuses, in segmented-control order.
const statuses = ['active', 'paused', 'archived'];

// The form's own state: the draft (what is typed stays while the row changes
// underneath), the slug's two modes, and how the last save went ("Saved."
// beside the Save button after an edit is written).
const state = reactive({
    form: {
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
    },
    // Create mode: the slug auto-follows the name until the user edits it by hand.
    slugTouched: false,
    // Edit mode: the slug is read-only behind an Edit button until opened.
    editingSlug: false,
    submitting: false,
    saved: false,
    formError: null,
});
const form = state.form;

// Turn a title into a URL-safe slug: lowercase, non-alphanumerics to hyphens,
// no leading/trailing or doubled hyphens.
function slugify(value) {
    return value
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

// Create mode: the slug follows the name until the user edits it by hand,
// after which it is left alone.
watch(
    () => form.name,
    (name) => {
        if (isCreate.value && !state.slugTouched) {
            form.slug = slugify(name);
        }
    },
);

// Edit mode: opening the slug editor reveals the input, Cancel restores the
// original and hides it again.
function editSlug() {
    state.editingSlug = true;
}

function cancelSlug() {
    form.slug = props.project.slug;
    state.editingSlug = false;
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
    state.formError = null;

    let config;
    try {
        config = parseConfig();
    } catch {
        state.formError = 'Config must be valid JSON (an object).';
        return;
    }

    state.submitting = true;
    state.saved = false;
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
            state.editingSlug = false;
            state.saved = true;
            emit('saved', updated);
        }
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            state.formError = Object.values(e.body.errors)[0]?.[0] ?? 'Could not save.';
        } else {
            state.formError = 'Could not save the project. Please try again.';
        }
    } finally {
        state.submitting = false;
    }
}
</script>

<template>
    <form v-if="canEdit" class="form form--readable" @submit.prevent="submit">
        <p v-if="state.formError" class="field__error">{{ state.formError }}</p>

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
                @input="state.slugTouched = true"
            >

            <template v-else-if="state.editingSlug">
                <input class="field__input" name="slug" v-model="form.slug" required>
                <div class="form__actions">
                    <button type="button" class="btn" @click="cancelSlug">Cancel</button>
                </div>
            </template>

            <div v-else class="field__readout">
                <span name="slug-value">{{ form.slug }}</span>
                <IconButton icon="edit" label="Edit slug" @click="editSlug" />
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

        <!-- Raw per-project config is rarely touched: it stays folded away. -->
        <details class="field">
            <summary class="field__label">Advanced: config (JSON)</summary>
            <textarea class="field__input" name="config" v-model="form.config" rows="4" spellcheck="false" aria-label="Config (JSON)"></textarea>
        </details>

        <div class="form__actions">
            <p v-if="state.saved" class="form__saved" role="status">Saved.</p>
            <!-- Only the create modal has something to cancel out of; the
                 Settings page is a place, not a dialog. -->
            <button v-if="isCreate" type="button" class="btn" @click="emit('cancel')">Cancel</button>
            <button type="submit" class="btn btn--primary" :disabled="state.submitting">
                {{ isCreate ? 'Create' : 'Save' }}
            </button>
        </div>
    </form>

    <!-- Read-only view for a viewer who cannot update. Values are shown as
         plain text, not boxed fields. -->
    <div v-else class="form form--readonly form--readable">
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
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { apiGet, apiPatch, apiDelete, ApiError } from '../api.js';
import { STATUSES, STATUS_LABELS } from '../storyStatus.js';

const props = defineProps({
    slug: { type: String, required: true },
    storySlug: { type: String, required: true },
});

const router = useRouter();

const story = ref(null);
const loading = ref(true);
const noAccess = ref(false);

const form = reactive({
    title: '',
    slug: '',
    description: '',
    acceptance_criteria: '',
    status: 'backlog',
});
const reopen = ref(false);

const errors = ref({});
const formError = ref(null);
const submitting = ref(false);
const saved = ref(false);
const confirmingDelete = ref(false);
const deleting = ref(false);

const canEdit = computed(() => story.value?.can?.update === true);
const canDelete = computed(() => story.value?.can?.delete === true);
// Reopen control only matters when leaving a done story for an active state.
const showReopen = computed(() => story.value?.status === 'done');

function hydrate(data) {
    story.value = data;
    form.title = data.title ?? '';
    form.slug = data.slug ?? '';
    form.description = data.description ?? '';
    form.acceptance_criteria = data.acceptance_criteria ?? '';
    form.status = data.status ?? 'backlog';
}

async function load() {
    loading.value = true;
    noAccess.value = false;
    try {
        const payload = await apiGet(`/api/projects/${props.slug}/stories/${props.storySlug}`);
        hydrate(payload.data);
    } catch (e) {
        // 404/403 (and any failure) collapse to a friendly no-access view.
        noAccess.value = true;
        void e;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

async function save() {
    submitting.value = true;
    saved.value = false;
    errors.value = {};
    formError.value = null;
    try {
        const body = {
            title: form.title,
            slug: form.slug,
            description: form.description,
            acceptance_criteria: form.acceptance_criteria,
            status: form.status,
        };
        if (reopen.value) {
            body.reopen = true;
        }
        const payload = await apiPatch(
            `/api/projects/${props.slug}/stories/${props.storySlug}`,
            body,
        );
        hydrate(payload.data);
        saved.value = true;
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            errors.value = e.body.errors;
        } else {
            formError.value = 'Could not save the story. Please try again.';
        }
    } finally {
        submitting.value = false;
    }
}

async function doDelete() {
    deleting.value = true;
    try {
        await apiDelete(`/api/projects/${props.slug}/stories/${props.storySlug}`);
        // Delete soft-archives server-side; send the user back to the project.
        router.push(`/projects/${props.slug}`);
    } catch {
        formError.value = 'Could not delete the story. Please try again.';
        confirmingDelete.value = false;
    } finally {
        deleting.value = false;
    }
}
</script>

<template>
    <section class="story-edit">
        <router-link class="story-edit__back" :to="`/projects/${slug}`">← Back to project</router-link>

        <p v-if="loading" class="story-edit__status">Loading story…</p>

        <div v-else-if="noAccess" class="story-edit__no-access">
            <h1 class="story-edit__heading">No access</h1>
            <p>You don't have access to this story, or it doesn't exist.</p>
        </div>

        <template v-else-if="story">
            <h1 class="story-edit__heading">{{ story.title }}</h1>

            <!-- Editable form for users who can update the story. -->
            <form v-if="canEdit" class="form story-edit__form" @submit.prevent="save">
                <p v-if="formError" class="story-edit__error">{{ formError }}</p>

                <label class="field">
                    <span class="field__label">Title</span>
                    <input class="field__input" name="title" v-model="form.title" required />
                    <span v-if="errors.title" class="story-edit__error">{{ errors.title[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Slug</span>
                    <input class="field__input" name="slug" v-model="form.slug" required />
                    <span v-if="errors.slug" class="story-edit__error">{{ errors.slug[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea class="field__input" name="description" v-model="form.description" rows="6"></textarea>
                    <span v-if="errors.description" class="story-edit__error">{{ errors.description[0] }}</span>
                </label>
                <div class="story-edit__preview-wrap">
                    <span class="field__label">Preview</span>
                    <div class="story-edit__preview">{{ form.description }}</div>
                </div>

                <label class="field">
                    <span class="field__label">Acceptance criteria</span>
                    <textarea class="field__input" name="acceptance_criteria" v-model="form.acceptance_criteria" rows="4"></textarea>
                    <span v-if="errors.acceptance_criteria" class="story-edit__error">{{ errors.acceptance_criteria[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Status</span>
                    <select class="field__input" name="status" v-model="form.status">
                        <option v-for="s in STATUSES" :key="s" :value="s">{{ STATUS_LABELS[s] }}</option>
                    </select>
                    <span v-if="errors.status" class="story-edit__error">{{ errors.status[0] }}</span>
                </label>

                <label v-if="showReopen" class="field field--inline">
                    <input type="checkbox" v-model="reopen" />
                    <span>Reopen this done story</span>
                </label>

                <div class="form__actions">
                    <button type="submit" class="btn btn--primary story-edit__save" :disabled="submitting">Save</button>
                    <button
                        v-if="canDelete"
                        type="button"
                        class="btn btn--outline story-edit__delete"
                        @click="confirmingDelete = true"
                    >Delete</button>
                </div>

                <p v-if="saved" class="story-edit__saved" role="status">Saved.</p>
            </form>

            <!-- Read-only rendering for users without edit rights. -->
            <dl v-else class="story-edit__readonly">
                <dt>Slug</dt><dd>{{ story.slug }}</dd>
                <dt>Status</dt><dd>{{ STATUS_LABELS[story.status] ?? story.status }}</dd>
                <dt>Description</dt><dd class="story-edit__preview">{{ story.description }}</dd>
                <dt>Acceptance criteria</dt><dd class="story-edit__preview">{{ story.acceptance_criteria }}</dd>
            </dl>

            <!-- Delete confirmation prompt. -->
            <div v-if="confirmingDelete" class="story-edit__confirm" role="dialog" aria-label="Confirm delete">
                <p>Delete (archive) this story? It will be hidden from the default list.</p>
                <button type="button" class="btn btn--primary story-edit__confirm-delete" :disabled="deleting" @click="doDelete">
                    Yes, delete
                </button>
                <button type="button" class="btn btn--outline story-edit__cancel-delete" @click="confirmingDelete = false">
                    Cancel
                </button>
            </div>
        </template>
    </section>
</template>

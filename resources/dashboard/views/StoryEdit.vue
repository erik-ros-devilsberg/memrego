<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ApiError } from '../api.js';
import { useStoriesStore } from '../stores/stories.js';
import { STATUSES, STATUS_LABELS, transitionOptions } from '../storyStatus.js';
import VoteControl from '../components/VoteControl.vue';
import StoryComments from '../components/StoryComments.vue';

const props = defineProps({
    slug: { type: String, required: true },
    storySlug: { type: String, required: true },
});

const router = useRouter();
const storiesStore = useStoriesStore();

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

// Only offer statuses the API will accept from the current one, so the user
// can't pick an illegal transition (e.g. backlog -> done) and hit a 422 on save.
// Reopening a done story unlocks backlog as a target.
const statusOptions = computed(() => {
    if (! story.value) {
        return STATUSES;
    }
    const from = story.value.status;
    const allowed = new Set(transitionOptions(from));
    if (from === 'done' && reopen.value) {
        allowed.add('backlog');
    }
    return STATUSES.filter((s) => allowed.has(s));
});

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
        // Resolve from the store's cached list (the index carries full fields);
        // only hit the API for a cold deep-link the list has not loaded.
        const data = storiesStore.findStory(props.slug, props.storySlug)
            ?? await storiesStore.fetchOne(props.slug, props.storySlug);
        hydrate(data);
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
        // Save through the store so the list reflects the change without a reload.
        const updated = await storiesStore.update(props.slug, props.storySlug, body);
        hydrate(updated);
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
        // Delete soft-archives server-side; the store folds the archived story
        // back into the cached list, then send the user back to the project.
        await storiesStore.remove(props.slug, props.storySlug);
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
            <div class="story-edit__title-row">
                <h1 class="story-edit__heading">{{ story.title }}</h1>
                <!-- Votes fold into the store's cached list; hydrate the local
                     copy so the counts here update in place too. -->
                <VoteControl :slug="slug" :story="story" @updated="hydrate" />
            </div>

            <!-- Editable form for users who can update the story. -->
            <form v-if="canEdit" class="form story-edit__form" @submit.prevent="save">
                <p v-if="formError" class="field__error">{{ formError }}</p>

                <label class="field">
                    <span class="field__label">Title</span>
                    <input class="field__input" name="title" v-model="form.title" required />
                    <span v-if="errors.title" class="field__error">{{ errors.title[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Slug</span>
                    <input class="field__input" name="slug" v-model="form.slug" required />
                    <span v-if="errors.slug" class="field__error">{{ errors.slug[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea class="field__input" name="description" v-model="form.description" rows="6"></textarea>
                    <span v-if="errors.description" class="field__error">{{ errors.description[0] }}</span>
                </label>
                <div class="field">
                    <span class="field__label">Preview</span>
                    <div class="field__preview">{{ form.description }}</div>
                </div>

                <label class="field">
                    <span class="field__label">Acceptance criteria</span>
                    <textarea class="field__input" name="acceptance_criteria" v-model="form.acceptance_criteria" rows="4"></textarea>
                    <span v-if="errors.acceptance_criteria" class="field__error">{{ errors.acceptance_criteria[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Status</span>
                    <select class="field__select" name="status" v-model="form.status">
                        <option v-for="s in statusOptions" :key="s" :value="s">{{ STATUS_LABELS[s] }}</option>
                    </select>
                    <span v-if="errors.status" class="field__error">{{ errors.status[0] }}</span>
                </label>

                <label v-if="showReopen" class="field field--inline">
                    <input type="checkbox" v-model="reopen" />
                    <span>Reopen this done story</span>
                </label>

                <div class="form__actions form__actions--split">
                    <div class="form__actions__left">
                        <button
                            v-if="canDelete"
                            type="button"
                            class="btn btn--danger"
                            @click="confirmingDelete = true"
                        >Delete</button>
                    </div>
                    <div class="form__actions__right">
                        <button
                            type="button"
                            class="btn"
                            @click="router.push(`/projects/${slug}`)"
                        >Cancel</button>
                        <button type="submit" class="btn btn--primary" :disabled="submitting">Save</button>
                    </div>
                </div>

                <p v-if="saved" class="story-edit__saved" role="status">Saved.</p>
            </form>

            <!-- Read-only rendering for users without edit rights. -->
            <dl v-else class="story-edit__readonly">
                <dt>Slug</dt><dd>{{ story.slug }}</dd>
                <dt>Status</dt><dd>{{ STATUS_LABELS[story.status] ?? story.status }}</dd>
                <dt>Description</dt><dd class="field__preview">{{ story.description }}</dd>
                <dt>Acceptance criteria</dt><dd class="field__preview">{{ story.acceptance_criteria }}</dd>
            </dl>

            <!-- Delete confirmation prompt. -->
            <div v-if="confirmingDelete" class="row row--confirm" role="dialog" aria-label="Confirm delete">
                <p>Delete (archive) this story? It will be hidden from the default list.</p>
                <button type="button" class="btn btn--danger" :disabled="deleting" @click="doDelete">
                    Yes, delete
                </button>
                <button type="button" class="btn" @click="confirmingDelete = false">
                    Cancel
                </button>
            </div>

            <!-- Comments: any member may add; edit/delete per comment. -->
            <StoryComments :slug="slug" :story-slug="storySlug" />
        </template>
    </section>
</template>

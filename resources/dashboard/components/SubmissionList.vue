<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useStoriesStore } from '../stores/stories.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import SubmissionForm from './SubmissionForm.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

// Read this project's submissions from the shared store. The slug is fixed for
// the component's life (the detail view remounts per project), so a single
// reactive bucket is enough — its fields drive the list.
const submissionsStore = useSubmissionsStore();
const bucket = submissionsStore.for(props.slug);

const showForm = ref(false);
const editing = ref(null); // the submission being edited, or null for a new one

onMounted(() => submissionsStore.load(props.slug));

// Triage: the product owner (or an admin) sets a request's status and the story
// that covers it right in the row. The project's stories are only fetched once
// some row is triageable, so other roles never pay for the picker.
const statuses = ['new', 'promoted', 'declined'];
const storiesStore = useStoriesStore();
const stories = storiesStore.for(props.slug);
const canTriageAny = computed(() => bucket.items.some((s) => s.can?.triage));
watch(canTriageAny, (yes) => { if (yes) storiesStore.load(props.slug); }, { immediate: true });

const triageError = ref(false);

// On failure the row's data is unchanged, so Vue won't re-render the select;
// put it back to the saved value by hand.
async function triage(submission, fields, select, saved) {
    triageError.value = false;
    try {
        await submissionsStore.update(props.slug, submission.id, fields);
    } catch {
        triageError.value = true;
        select.value = saved;
    }
}

function setStatus(submission, select) {
    triage(submission, { status: select.value }, select, submission.status);
}

function setStory(submission, select) {
    const id = select.value === '' ? null : Number(select.value);
    triage(submission, { user_story_id: id }, select, submission.user_story_id ?? '');
}

function openNew() {
    editing.value = null;
    showForm.value = true;
}

function openEdit(submission) {
    editing.value = submission;
    showForm.value = true;
}

function close() {
    showForm.value = false;
    editing.value = null;
}
</script>

<template>
    <div class="submission-list">
        <div class="submission-list__header">
            <button
                v-if="bucket.canCreate"
                type="button"
                class="btn btn--primary"
                @click="openNew"
            >New request</button>
        </div>

        <p v-if="triageError" class="submission-list__status submission-list__status--error">
            Could not save the change.
        </p>

        <p v-if="bucket.loading" class="submission-list__status">Loading requests…</p>
        <p v-else-if="bucket.error" class="submission-list__status submission-list__status--error">
            Could not load requests.
        </p>
        <p v-else-if="bucket.items.length === 0" class="submission-list__empty">
            No requests yet.
        </p>

        <ul v-else class="rows">
            <li v-for="s in bucket.items" :key="s.id" class="row row--stack">
                <!-- Status leads (it is what a submitter checks for); the type
                     pill sits at the far end. -->
                <div class="submission-row__head">
                    <select
                        v-if="s.can?.triage"
                        class="field__select field__select--compact"
                        name="status"
                        aria-label="Request status"
                        :value="s.status"
                        @change="setStatus(s, $event.target)"
                    >
                        <option v-for="st in statuses" :key="st" :value="st">{{ st }}</option>
                    </select>
                    <span v-else class="row__status">{{ s.status }}</span>
                    <span class="row__title">{{ s.title }}</span>
                    <span :class="['badge', `badge--${s.type}`, 'submission-row__type']">{{ s.type }}</span>
                </div>
                <p v-if="s.body" class="row__body">{{ s.body }}</p>
                <div class="submission-row__foot">
                    <select
                        v-if="s.can?.triage"
                        class="field__select field__select--compact"
                        name="user_story_id"
                        aria-label="Covering story"
                        :value="s.user_story_id ?? ''"
                        @change="setStory(s, $event.target)"
                    >
                        <option value="">No story</option>
                        <option v-for="story in stories.items" :key="story.id" :value="story.id">{{ story.title }}</option>
                    </select>
                    <!-- Where the request ended up. -->
                    <router-link
                        v-if="s.user_story"
                        class="row__meta"
                        :to="`/projects/${slug}/stories/${s.user_story.slug}`"
                    >{{ s.user_story.title }}</router-link>
                    <button
                        v-if="s.can?.update"
                        type="button"
                        class="btn"
                        @click="openEdit(s)"
                    >Edit</button>
                </div>
            </li>
        </ul>

        <!-- The form writes through the store, so the list updates reactively;
             it only needs to close when the form is done. -->
        <SubmissionForm
            v-if="showForm"
            :slug="slug"
            :submission="editing"
            @close="close"
        />
    </div>
</template>

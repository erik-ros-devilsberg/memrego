<script setup>
import { computed, ref } from 'vue';
import { shortDate } from '../dates.js';
import { requestPill } from '../submissionStatus.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import DeclineDialog from './DeclineDialog.vue';
import IconButton from './IconButton.vue';
import StoryPicker from './StoryPicker.vue';
import SubmissionForm from './SubmissionForm.vue';

// The selected request, right of the requests list: read it and decide on it
// without a modal in between. A triager (product owner or admin) declines or
// reopens a request without a story, and attaches, swaps or removes the
// covering story; a done request is a record of what shipped it.
const props = defineProps({
    slug: { type: String, required: true },
    submission: { type: Object, required: true },
});

const submissionsStore = useSubmissionsStore();

const editing = ref(false);
const picking = ref(false);
const declining = ref(false);
const error = ref(false);

const s = computed(() => props.submission);
const done = computed(() => s.value.status === 'done');
const canTriage = computed(() => s.value.can?.triage === true && !done.value);
const storyLabel = computed(() => (s.value.user_story ? `Story: ${s.value.user_story.title}` : 'Add to story'));

const facts = computed(() => [
    s.value.filed_by ? `filed by ${s.value.filed_by.name}` : null,
    shortDate(s.value.created_at),
].filter(Boolean).join(' · '));

async function reopen() {
    error.value = false;
    try {
        await submissionsStore.reopen(props.slug, s.value.id);
    } catch {
        error.value = true;
    }
}
</script>

<template>
    <section class="card">
        <div class="title-row">
            <h2 class="page-bar__title">{{ s.title }}</h2>
            <IconButton
                v-if="s.can?.update && !done"
                icon="edit"
                label="Edit request"
                @click="editing = true"
            />
        </div>
        <p class="row__meta">
            <span :class="['badge', `badge--${s.type}`]">{{ requestPill(s) }}</span>
            <template v-if="facts"> · {{ facts }}</template>
        </p>

        <p v-if="s.body" class="prose">{{ s.body }}</p>

        <p v-if="s.status === 'declined' && s.decline_reason" class="row__meta">
            Declined: {{ s.decline_reason }}
        </p>

        <p v-if="done && s.user_story" class="row__meta">
            Shipped with
            <router-link :to="`/projects/${slug}/stories/${s.user_story.slug}`"><strong>{{ s.user_story.title }}</strong></router-link>
        </p>
        <p v-else-if="!canTriage && s.user_story" class="row__meta">
            Covered by
            <router-link :to="`/projects/${slug}/stories/${s.user_story.slug}`"><strong>{{ s.user_story.title }}</strong></router-link>
        </p>

        <div v-if="canTriage" class="action-group">
            <div class="segmented">
                <!-- Only a request without a story has a status of its own. -->
                <template v-if="!s.user_story">
                    <button v-if="s.status === 'declined'" type="button" class="btn" @click="reopen">Reopen</button>
                    <button v-else type="button" class="btn" @click="declining = true">Decline</button>
                </template>
                <button
                    type="button"
                    :class="['btn', { 'btn--label': s.user_story }]"
                    :title="s.user_story ? storyLabel : undefined"
                    @click="picking = true"
                >{{ storyLabel }}</button>
            </div>
        </div>
        <p v-if="error" class="field__error" role="alert">Could not save the change.</p>

        <SubmissionForm v-if="editing" :slug="slug" :submission="s" @close="editing = false" />
        <StoryPicker v-if="picking" :slug="slug" :submission="s" @close="picking = false" />
        <DeclineDialog v-if="declining" :slug="slug" :submission="s" @close="declining = false" />
    </section>
</template>

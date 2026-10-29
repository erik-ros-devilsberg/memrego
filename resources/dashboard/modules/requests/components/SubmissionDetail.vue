<script setup>
import { computed, reactive } from 'vue';
import { shortDate } from '../../../shared/dates.js';
import { DELETED_USER } from '../../../shared/text.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import { requestNumber } from '../submissionStatus.js';
import DeclineDialog from './DeclineDialog.vue';
import ImageLightbox from './ImageLightbox.vue';
import MoveDialog from './MoveDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';
import VoteControl from '../../../shared/components/VoteControl.vue';
import CommentThread from '../../comments/components/CommentThread.vue';
import StoryPicker from './StoryPicker.vue';
import SubmissionForm from './SubmissionForm.vue';

// The open request, folded out under its row in the requests list (which
// carries the title and pill): read it and decide on it without a modal in
// between. A triager (product owner or admin) declines or reopens a request
// without a story, and attaches, swaps or removes the covering story; a done
// request is a record of what shipped it. The submitter or a product owner moves
// a request filed in the wrong project (no story attached) to one of theirs. Its images show as thumbnails under
// the body; one opens large in the lightbox. Which dialog is open, and which
// image, is the store's (`dialog`, `viewing`). Any member votes up or down on an
// open (new or promoted) request; a done or declined one shows its tally only.
// The comment thread closes the detail, for every viewer.
const props = defineProps({
    slug: { type: String, required: true },
    submission: { type: Object, required: true },
});

const submissionsStore = useSubmissionsStore();

const done = computed(() => props.submission.status === 'done');
const canTriage = computed(() => props.submission.can?.triage === true && !done.value);
const canEdit = computed(() => props.submission.can?.update === true && !done.value);
// The server offers Move only while no story is attached (the story's project owns it).
const canMove = computed(() => props.submission.can?.move === true && !done.value);
const storyLabel = computed(() => `Story: ${props.submission.user_story?.title}`);

// The component's own state: whether a vote is on its way.
const state = reactive({ voting: false });
const votable = computed(() => ['new', 'promoted'].includes(props.submission.status));

async function cast(write) {
    state.voting = true;
    try {
        await write();
    } catch {
        // Non-critical: the tally stays; the next load reconciles.
    } finally {
        state.voting = false;
    }
}

const facts = computed(() => [
    `filed by ${props.submission.filed_by?.name ?? DELETED_USER}`,
    shortDate(props.submission.created_at),
].filter(Boolean).join(' · '));

async function reopen() {
    submissionsStore.show(null);
    try {
        await submissionsStore.reopen(props.submission.id);
    } catch {
        submissionsStore.fail('Could not save the change.');
    }
}
</script>

<template>
    <section class="submission-detail" aria-label="Open request">
        <div class="page-bar">
            <p class="row__meta"><span class="row__slug">{{ requestNumber(submission) }}</span> · {{ facts }}</p>
            <VoteControl
                class="page-bar__end"
                :up="submission.up_votes ?? 0"
                :down="submission.down_votes ?? 0"
                :mine="submission.my_vote ?? null"
                :disabled="!votable || state.voting"
                @vote="(direction) => cast(() => submissionsStore.vote(submission.id, direction))"
                @withdraw="cast(() => submissionsStore.withdrawVote(submission.id))"
            />
        </div>

        <p v-if="submission.body" class="prose">{{ submission.body }}</p>

        <div v-if="submission.images?.length" class="thumbs">
            <button
                v-for="(image, i) in submission.images"
                :key="image.id"
                type="button"
                class="thumbs__item"
                :aria-label="`Open image ${i + 1}`"
                :title="`Open image ${i + 1}`"
                data-image
                @click="submissionsStore.view(i)"
            ><img :src="image.url" alt="" loading="lazy" /></button>
        </div>

        <p v-if="submission.status === 'declined' && submission.decline_reason" class="row__meta">
            Declined: {{ submission.decline_reason }}
        </p>

        <p v-if="done && submission.user_story" class="row__meta">
            Shipped with
            <router-link :to="`/projects/${slug}/stories/${submission.user_story.slug}`"><strong>{{ submission.user_story.title }}</strong></router-link>
        </p>
        <p v-else-if="!canTriage && submission.user_story" class="row__meta">
            Covered by
            <router-link :to="`/projects/${slug}/stories/${submission.user_story.slug}`"><strong>{{ submission.user_story.title }}</strong></router-link>
        </p>

        <!-- One centred group of icons; an attached story keeps its name on a label button. -->
        <div v-if="canTriage || canEdit || canMove" class="action-group">
            <div class="segmented">
                <template v-if="canTriage">
                    <!-- Only a request without a story has a status of its own. -->
                    <template v-if="!submission.user_story">
                        <IconButton v-if="submission.status === 'declined'" icon="reopen" label="Reopen" @click="reopen" />
                        <IconButton v-else icon="remove" label="Decline" @click="submissionsStore.show('decline')" />
                        <IconButton icon="link" label="Add to story" @click="submissionsStore.show('story')" />
                    </template>
                    <button
                        v-else
                        type="button"
                        class="btn btn--label"
                        :title="storyLabel"
                        @click="picking = true"
                    >{{ storyLabel }}</button>
                </template>
                <IconButton v-if="canEdit" icon="edit" label="Edit request" @click="submissionsStore.show('edit')" />
                <IconButton v-if="canMove" icon="next" label="Move to another project" @click="submissionsStore.show('move')" />
            </div>
        </div>
        <p v-if="!submissionsStore.selecting && submissionsStore.failure" class="field__error" role="alert">{{ submissionsStore.failure }}</p>

        <CommentThread :slug="slug" type="request" :owner="submission.id" :version="submission.updated_at" />

        <SubmissionForm v-if="submissionsStore.dialog === 'edit'" :slug="slug" :submission="submission" @close="submissionsStore.show(null)" />
        <StoryPicker v-if="submissionsStore.dialog === 'story'" :slug="slug" :submission="submission" @close="submissionsStore.show(null)" />
        <ImageLightbox
            v-if="submissionsStore.viewing !== null && submission.images?.length"
            :images="submission.images"
            :index="submissionsStore.viewing"
            @view="submissionsStore.view($event)"
            @close="submissionsStore.view(null)"
        />
        <DeclineDialog v-if="submissionsStore.dialog === 'decline'" :submission="submission" @close="submissionsStore.show(null)" />
        <MoveDialog v-if="submissionsStore.dialog === 'move'" :slug="slug" :submission="submission" @close="submissionsStore.show(null)" />
    </section>
</template>

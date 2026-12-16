<script setup>
import { computed } from 'vue';
import { shortDate } from '../../../shared/dates.js';
import { DELETED_USER } from '../../../shared/text.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import ImageLightbox from './ImageLightbox.vue';
import MoveDialog from './MoveDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';
import CommentThread from '../../comments/components/CommentThread.vue';
import StoryPicker from './StoryPicker.vue';
import SubmissionForm from './SubmissionForm.vue';

// The open request, folded out under its row in the requests list (which
// carries the title and pill): read it and decide on it without a modal in
// between. A triager (product owner or admin) sees the same two groups in every
// state, so no button moves: the story's button (Add to story without one)
// opens the story picker; Edit and Move stand apart. The status is decided in
// the form behind Edit. Someone who cannot triage sees where the request ended
// up instead, and only Edit and Move. The submitter or a product owner moves
// a request filed in the wrong project (no story attached) to one of theirs. Its images show as thumbnails under
// the body; one opens large in the lightbox. Which dialog is open, and which
// image, is the store's (`dialog`, `viewing`). The row above it carries the votes.
// The comment thread closes the detail, for every viewer.
const props = defineProps({
    slug: { type: String, required: true },
    submission: { type: Object, required: true },
});

const submissionsStore = useSubmissionsStore();

const done = computed(() => props.submission.status === 'done');
const canTriage = computed(() => props.submission.can?.triage === true);
// A done request is settled for its submitter; a triager may still change its status, in the form.
const canEdit = computed(() => props.submission.can?.update === true && (!done.value || canTriage.value));
// The server offers Move only while no story is attached (the story's project owns it).
const canMove = computed(() => props.submission.can?.move === true && !done.value);
const storyLabel = computed(() => (props.submission.user_story ? `Story: ${props.submission.user_story.title}` : 'Add to story'));

const facts = computed(() => [
    `filed by ${props.submission.filed_by?.name ?? DELETED_USER}`,
    shortDate(props.submission.created_at),
].filter(Boolean).join(' · '));
</script>

<template>
    <section class="submission-detail" aria-label="Open request">
        <div class="page-bar">
            <p class="row__meta">{{ facts }}</p>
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

        <p v-if="!canTriage && done && submission.user_story" class="row__meta">
            Shipped with
            <router-link :to="`/projects/${slug}/stories/${submission.user_story.slug}`"><strong>{{ submission.user_story.title }}</strong></router-link>
        </p>
        <p v-else-if="!canTriage && submission.user_story" class="row__meta">
            Covered by
            <router-link :to="`/projects/${slug}/stories/${submission.user_story.slug}`"><strong>{{ submission.user_story.title }}</strong></router-link>
        </p>

        <!-- The same two groups in every state, so no button moves: the story (or
             Add to story) for a triager, then Edit and Move. -->
        <div v-if="canTriage || canEdit || canMove" class="action-group">
            <div v-if="canTriage" class="segmented">
                <button
                    type="button"
                    class="btn btn--label"
                    :title="storyLabel"
                    data-action="story"
                    @click="submissionsStore.show('story')"
                >{{ storyLabel }}</button>
            </div>
            <div v-if="canEdit || canMove" class="segmented">
                <IconButton v-if="canEdit" icon="edit" label="Edit request" data-action="edit-request" @click="submissionsStore.show('edit')" />
                <IconButton v-if="canMove" icon="next" label="Move to another project" data-action="move-to-another-project" @click="submissionsStore.show('move')" />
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
        <MoveDialog v-if="submissionsStore.dialog === 'move'" :slug="slug" :submission="submission" @close="submissionsStore.show(null)" />
    </section>
</template>

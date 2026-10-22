<script setup>
import { computed, ref } from 'vue';
import { shortDate } from '../../../shared/dates.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import DeclineDialog from './DeclineDialog.vue';
import ImageLightbox from './ImageLightbox.vue';
import IconButton from '../../../shared/components/IconButton.vue';
import StoryPicker from './StoryPicker.vue';
import SubmissionForm from './SubmissionForm.vue';

// The open request, folded out under its row in the requests list (which
// carries the title and pill): read it and decide on it without a modal in
// between. A triager (product owner or admin) declines or
// reopens a request without a story, and attaches, swaps or removes the
// covering story; a done request is a record of what shipped it.
// Its images show as thumbnails under the body; one opens large in the
// lightbox, which steps through the others. Their links are signed and expire:
// when one no longer loads, the request is fetched once more for fresh links.
const props = defineProps({
    slug: { type: String, required: true },
    submission: { type: Object, required: true },
});

const submissionsStore = useSubmissionsStore();

const editing = ref(false);
const picking = ref(false);
const declining = ref(false);
const error = ref(false);
const viewing = ref(null); // index of the image open in the lightbox

const s = computed(() => props.submission);
const done = computed(() => s.value.status === 'done');
const canTriage = computed(() => s.value.can?.triage === true && !done.value);
const canEdit = computed(() => s.value.can?.update === true && !done.value);
const storyLabel = computed(() => `Story: ${s.value.user_story?.title}`);

const facts = computed(() => [
    s.value.filed_by ? `filed by ${s.value.filed_by.name}` : null,
    shortDate(s.value.created_at),
].filter(Boolean).join(' · '));

let refreshed = false;
function refreshLinks() {
    if (refreshed) return;
    refreshed = true;
    submissionsStore.fetchOne(props.slug, s.value.id).catch(() => {});
}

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
    <section class="submission-detail" aria-label="Open request">
        <p class="row__meta">{{ facts }}</p>

        <p v-if="s.body" class="prose">{{ s.body }}</p>

        <div v-if="s.images?.length" class="thumbs">
            <button
                v-for="(image, i) in s.images"
                :key="image.id"
                type="button"
                class="thumbs__item"
                :aria-label="`Open image ${i + 1}`"
                :title="`Open image ${i + 1}`"
                data-image
                @click="viewing = i"
            ><img :src="image.url" alt="" loading="lazy" @error="refreshLinks" /></button>
        </div>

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

        <!-- One centred group of icons; an attached story keeps its name on a label button. -->
        <div v-if="canTriage || canEdit" class="action-group">
            <div class="segmented">
                <template v-if="canTriage">
                    <!-- Only a request without a story has a status of its own. -->
                    <template v-if="!s.user_story">
                        <IconButton v-if="s.status === 'declined'" icon="reopen" label="Reopen" @click="reopen" />
                        <IconButton v-else icon="remove" label="Decline" @click="declining = true" />
                        <IconButton icon="link" label="Add to story" @click="picking = true" />
                    </template>
                    <button
                        v-else
                        type="button"
                        class="btn btn--label"
                        :title="storyLabel"
                        @click="picking = true"
                    >{{ storyLabel }}</button>
                </template>
                <IconButton v-if="canEdit" icon="edit" label="Edit request" @click="editing = true" />
            </div>
        </div>
        <p v-if="error" class="field__error" role="alert">Could not save the change.</p>

        <SubmissionForm v-if="editing" :slug="slug" :submission="s" @close="editing = false" />
        <StoryPicker v-if="picking" :slug="slug" :submission="s" @close="picking = false" />
        <ImageLightbox
            v-if="viewing !== null && s.images?.length"
            :images="s.images"
            :start="viewing"
            @close="viewing = null"
            @stale="refreshLinks"
        />
        <DeclineDialog v-if="declining" :slug="slug" :submission="s" @close="declining = false" />
    </section>
</template>

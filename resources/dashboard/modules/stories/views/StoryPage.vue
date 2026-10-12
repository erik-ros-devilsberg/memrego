<script setup>
import StoryWorkPackages from '../../sprints/components/StoryWorkPackages.vue';
import RequestPicker from '../../requests/components/RequestPicker.vue';
import StoryAccept from '../../sprints/components/StoryAccept.vue';
import { useWorkPackagesStore } from '../../sprints/stores/workPackages.js';
import { computed, inject, onMounted, ref, watch } from 'vue';
import { shortDate } from '../../../shared/dates.js';
import { sprintStatusLabel } from '../../sprints/sprintStatus.js';
import { useStoriesStore } from '../stores/stories.js';
import { storyPill, isReady } from '../storyStatus.js';
import { requestPill } from '../../requests/submissionStatus.js';
import { listItems } from '../../../shared/text.js';
import IconButton from '../../../shared/components/IconButton.vue';
import StoryArchiveDialog from '../components/StoryArchiveDialog.vue';
import StoryComments from '../components/StoryComments.vue';
import StoryEditDialog from '../components/StoryEditDialog.vue';
import StorySprintPicker from '../components/StorySprintPicker.vue';
import VoteControl from '../components/VoteControl.vue';

// The story page: its text (description, criteria, comments) in the wide
// column, its facts and actions (status, sprint, votes, requests) in the narrow
// one. Editing is a modal behind the pen by the title.
const props = defineProps({
    slug: { type: String, required: true },
    storySlug: { type: String, required: true },
});

const storiesStore = useStoriesStore();

const story = ref(null);
const loading = ref(true);
const noAccess = ref(false);

// The page always fetches: only the single-story response carries the sprint,
// the creator and the linked requests.
onMounted(async () => {
    try {
        story.value = await storiesStore.fetchOne(props.slug, props.storySlug);
    } catch {
        noAccess.value = true;
    } finally {
        loading.value = false;
    }
});

// Only a product owner (or an admin) links requests to a story; the API
// refuses anyone else. The role comes from the project layout.
const project = inject('project', null);
const canLink = computed(() => ['product-owner', 'admin'].includes(project?.value?.role));
// A stakeholder sees no sprint (the API sends none): no Sprint fact either.
const seesSprints = computed(() => project?.value?.can?.view_sprints !== false);
const linking = ref(false);

// A product owner accepts a ready story here too, as on the sprint page: in a
// running or review sprint, once all its work packages are done. Once
// accepted the button stays, reading Accepted.
const workPackagesStore = useWorkPackagesStore();
const acceptSprint = computed(() => (['in_progress', 'review'].includes(story.value?.sprint?.status) ? story.value.sprint.slug : null));
watch(acceptSprint, (slug) => { if (slug) workPackagesStore.load(props.slug, slug); }, { immediate: true });
const showAccept = computed(() => {
    if (!story.value?.can?.accept || !acceptSprint.value) return false;
    if (story.value.status === 'done') return true;
    return isReady(story.value, workPackagesStore.for(props.slug, acceptSprint.value).items);
});
function onAccepted(accepted) {
    story.value = { ...story.value, status: accepted.status };
}

// A link changes the story's requests: fetch the story again.
async function linked() {
    linking.value = false;
    story.value = await storiesStore.fetchOne(props.slug, props.storySlug);
}

// A vote answers with the plain story shape; keep the page's details.
function take(fresh) {
    story.value = { ...story.value, ...fresh };
    modal.value = null;
}

const modal = ref(null); // 'edit' | 'sprint' | 'archive' | null
const restoring = ref(false);
const actionError = ref(null);

const canEdit = computed(() => story.value?.can?.update === true);
const canArchive = computed(() => story.value?.can?.delete === true);
const archived = computed(() => story.value?.status === 'archived');
const plannable = computed(() => canEdit.value && !['done', 'archived'].includes(story.value?.status));

const criteria = computed(() => listItems(story.value?.acceptance_criteria));
const created = computed(() =>
    [shortDate(story.value?.created_at), story.value?.created_by_name ? `by ${story.value.created_by_name}` : '']
        .filter(Boolean)
        .join(' '),
);

async function restore() {
    restoring.value = true;
    actionError.value = null;
    try {
        take(await storiesStore.update(props.slug, props.storySlug, { status: 'backlog' }));
    } catch {
        actionError.value = 'Could not restore the story. Please try again.';
    } finally {
        restoring.value = false;
    }
}

// A story in a proposed or running sprint shows its work packages here.
const workSprint = computed(() => (['proposed', 'in_progress'].includes(story.value?.sprint?.status) ? story.value.sprint.slug : null));
</script>

<template>
    <section class="story-page">
        <p v-if="loading" class="row__meta">Loading story…</p>

        <div v-else-if="noAccess" class="stack stack--tight">
            <h1 class="card__title">No access</h1>
            <p class="row__meta">You don't have access to this story, or it doesn't exist.</p>
        </div>

        <template v-else-if="story">
            <!-- The title, then the story's actions top left, as on the sprint page. -->
            <header class="stack stack--tight">
                <div class="page-bar">
                    <h2 class="page-bar__title">{{ story.title }}</h2>
                    <IconButton v-if="canEdit" icon="edit" label="Edit story" @click="modal = 'edit'" />
                </div>
                <div v-if="showAccept || plannable || canArchive || (archived && canEdit)" class="page-bar" data-actions>
                    <StoryAccept
                        v-if="showAccept"
                        :slug="slug"
                        :story="story"
                        :definition-of-done="project?.value?.definition_of_done ?? []"
                        @accepted="onAccepted"
                    />
                    <button v-if="plannable" type="button" class="btn" @click="modal = 'sprint'">
                        {{ story.sprint ? 'Change sprint' : 'Add to sprint' }}
                    </button>
                    <button v-if="canArchive && !archived" type="button" class="btn" @click="modal = 'archive'">Archive</button>
                    <button v-if="archived && canEdit" type="button" class="btn" :disabled="restoring" @click="restore">Restore</button>
                </div>
                <p v-if="actionError" class="field__error" role="alert">{{ actionError }}</p>
            </header>

            <div class="columns columns--wide-first">
                <div class="stack">
                    <section class="card">
                        <h3 class="section-title">Description</h3>
                        <p v-if="story.description" class="prose">{{ story.description }}</p>
                        <p v-else class="row__meta">No description yet.</p>
                    </section>
                    <section class="card">
                        <h3 class="section-title">Acceptance criteria</h3>
                        <ul v-if="criteria.length" class="prose-list" aria-label="Acceptance criteria">
                            <li v-for="(item, i) in criteria" :key="i">{{ item }}</li>
                        </ul>
                        <p v-else class="row__meta">No criteria yet.</p>
                    </section>
                    <StoryWorkPackages v-if="workSprint" :slug="slug" :sprint-slug="workSprint" :story-slug="storySlug" />
                    <StoryComments :slug="slug" :story-slug="storySlug" />
                </div>

                <aside class="stack">
                    <section class="card" aria-label="Story facts">
                        <dl class="story-edit__readonly">
                            <dt>Status</dt>
                            <dd><span class="badge">{{ storyPill(story.status) }}</span></dd>
                            <template v-if="seesSprints">
                                <dt>Sprint</dt>
                                <dd>
                                    <router-link v-if="story.sprint" :to="`/projects/${slug}/sprints/${story.sprint.slug}`">{{ story.sprint.name }}</router-link>
                                    <template v-else>Not planned</template>
                                    <span v-if="story.sprint" class="row__meta"> · {{ sprintStatusLabel(story.sprint.status) }}</span>
                                </dd>
                            </template>
                            <dt>Votes</dt>
                            <dd><VoteControl :slug="slug" :story="story" @updated="take" /></dd>
                            <dt>Slug</dt>
                            <dd class="row__slug">{{ story.slug }}</dd>
                            <dt>Created</dt>
                            <dd>{{ created }}</dd>
                        </dl>
                    </section>

                    <section class="card" aria-label="Requests">
                        <div class="title-row">
                            <h3 class="section-title">Requests · {{ story.requests?.length ?? 0 }}</h3>
                            <IconButton v-if="canLink" icon="link" label="Link a request" @click="linking = true" />
                        </div>
                        <ul v-if="story.requests?.length" class="rows">
                            <li v-for="request in story.requests" :key="request.id">
                                <router-link
                                    class="row row--stack row--link"
                                    :to="{ path: `/projects/${slug}/requests`, query: { request: request.id } }"
                                >
                                    <span class="row__title">{{ request.title }}</span>
                                    <span class="row__meta">{{ requestPill(request) }}</span>
                                </router-link>
                            </li>
                        </ul>
                        <p v-else class="row__meta">No requests point at this story.</p>
                        <RequestPicker v-if="linking" :slug="slug" :story-id="story.id" @linked="linked" @close="linking = false" />
                    </section>
                </aside>
            </div>

            <StoryEditDialog v-if="modal === 'edit'" :slug="slug" :story="story" @saved="take" @close="modal = null" />
            <StorySprintPicker v-if="modal === 'sprint'" :slug="slug" :story="story" @saved="take" @close="modal = null" />
            <StoryArchiveDialog v-if="modal === 'archive'" :slug="slug" :story="story" @saved="take" @close="modal = null" />
        </template>
    </section>
</template>

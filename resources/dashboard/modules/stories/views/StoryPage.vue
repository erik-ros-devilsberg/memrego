<script setup>
import RequestPicker from '../../requests/components/RequestPicker.vue';
import StoryAccept from '../../sprints/components/StoryAccept.vue';
import { useWorkPackagesStore } from '../../sprints/stores/workPackages.js';
import { computed, inject, onMounted, ref, watch } from 'vue';
import { shortDate } from '../../../shared/dates.js';
import { sprintStatusLabel } from '../../sprints/sprintStatus.js';
import { useStoriesStore } from '../stores/stories.js';
import { useCommentsStore } from '../stores/comments.js';
import { storyPill, isReady } from '../storyStatus.js';
import { requestPill } from '../../requests/submissionStatus.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';
import { listItems } from '../../../shared/text.js';
import IconButton from '../../../shared/components/IconButton.vue';
import StoryArchiveDialog from '../components/StoryArchiveDialog.vue';
import { sessionRef } from '../../../shared/session.js';
import { useLive } from '../../../shared/live.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import StoryComments from '../components/StoryComments.vue';
import StoryEditDialog from '../components/StoryEditDialog.vue';
import StorySprintPicker from '../components/StorySprintPicker.vue';
import VoteControl from '../components/VoteControl.vue';

// The story page, laid out as the sprint page: the title with its pen, a quiet
// line saying where the story stands (status, sprint) with the votes, then a
// tab bar with the story's actions and three tabs: Story (description and
// criteria; the page opens here), Comments and Requests. Editing is a modal
// behind the pen. The story's work packages are not here: they belong to its
// sprint and are worked on the sprint page.
const props = defineProps({
    slug: { type: String, required: true },
    storySlug: { type: String, required: true },
});

const storiesStore = useStoriesStore();

// Opening the story counts as interacting with it: its changed mark goes.
useLiveEventsStore().seen(props.slug, `story:${props.storySlug}`);

const story = ref(null);
const loading = ref(true);
const noAccess = ref(false);

// The story shows at once when the store holds it (the list was loaded with
// the project). Only the single-story response carries the sprint and the
// creator, so that is fetched once, when the store does not
// have it yet; until then nothing that depends on it shows a guess.
const complete = computed(() => Array.isArray(story.value?.requests));
const known = storiesStore.findStory(props.slug, props.storySlug);
if (known) {
    story.value = known;
    loading.value = false;
}

onMounted(async () => {
    if (complete.value) return;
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

// The story's requests are the requests store's (loaded with the project), so
// a link, or any change to one of them, shows here without a fetch.
const submissionsStore = useSubmissionsStore();
const requests = computed(() => (story.value ? submissionsStore.forStory(story.value.id) : []));

// Live: a pushed change to this story or to a sprint (it may be its sprint)
// reloads it (live.js); a work package change in its sprint reloads those,
// which decide whether it can be accepted. A request change reaches the page
// through the requests store. A failed reload keeps what shows.
useLive(props.slug, async (event) => {
    try {
        if (event.kind === 'request') return;
        if (event.kind === 'work_package') {
            if (event.sprint === acceptSprint.value) await workPackagesStore.load(props.slug, acceptSprint.value, { silent: true });
            return;
        }
        if (event.kind === 'story' && event.slug !== props.storySlug) return;
        story.value = await storiesStore.fetchOne(props.slug, props.storySlug);
    } catch {
        // The next change tries again.
    }
});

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
const plannable = computed(() => complete.value && canEdit.value && !['done', 'archived'].includes(story.value?.status));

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

// The tabs, with their counts. Comments are counted from the comments the
// Comments tab loads, so a new one counts at once.
const commentsStore = useCommentsStore();
// The chosen tab is remembered for the session, on every story.
const tab = sessionRef('story-tab', 'story');
const tabs = computed(() => [
    { key: 'story', label: 'Story' },
    { key: 'comments', label: 'Comments', count: commentsStore.for(props.slug, props.storySlug).items.length },
    { key: 'requests', label: 'Requests', count: submissionsStore.loaded ? requests.value.length : undefined },
]);
</script>

<template>
    <section class="stack">
        <p v-if="loading" class="row__meta">Loading story…</p>

        <div v-else-if="noAccess" class="stack stack--tight">
            <h1 class="card__title">No access</h1>
            <p class="row__meta">You don't have access to this story, or it doesn't exist.</p>
        </div>

        <template v-else-if="story">
            <!-- As the sprint page: breadcrumb, title and pen, a quiet line, then
                 a tab bar with the story's actions and the tabs, in one column. -->
            <header class="stack stack--tight list-page" data-header>
                <nav class="breadcrumb" aria-label="Breadcrumb">
                    <router-link :to="`/projects/${slug}/stories`">Stories</router-link>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page">{{ story.title }}</span>
                </nav>
                <div class="page-bar page-bar--title" data-title>
                    <h1 class="card__title">{{ story.title }}</h1>
                    <IconButton v-if="canEdit" class="page-bar__end" icon="edit" label="Edit story" @click="modal = 'edit'" />
                </div>
                <!-- Where it stands (status and sprint), the votes at the far end. -->
                <div class="page-bar" data-story-when>
                    <span class="row__meta">
                        {{ storyPill(story.status) }}<template v-if="seesSprints && complete"> · <router-link
                            v-if="story.sprint"
                            :to="`/projects/${slug}/sprints/${story.sprint.slug}`"
                        >{{ story.sprint.name }}</router-link><template v-else>Not planned</template></template>
                    </span>
                    <VoteControl class="page-bar__end" :slug="slug" :story="story" @updated="take" />
                </div>
            </header>

            <div class="page-bar page-bar--tabs list-page" data-story-bar>
                <nav class="tabs" role="tablist" aria-label="Story">
                    <button
                        v-for="t in tabs"
                        :key="t.key"
                        type="button"
                        role="tab"
                        :class="['tabs__tab', { 'tabs__tab--active': tab === t.key }]"
                        :aria-selected="tab === t.key ? 'true' : 'false'"
                        @click="tab = t.key"
                    >{{ t.label }}<span v-if="t.count !== undefined" class="badge badge--count">{{ t.count }}</span></button>
                </nav>
                <div v-if="showAccept || plannable || canArchive || (archived && canEdit)" class="action-group" data-actions>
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
            </div>
            <p v-if="actionError" class="field__error list-page" role="alert">{{ actionError }}</p>

            <!-- Story: the text to read as white boxes on the tab's grey card. -->
            <section v-show="tab === 'story'" class="card list-page" role="tabpanel" aria-label="Story" data-story-panel="story">
                <section class="card card--paper" aria-label="Description">
                    <h2 class="section-title">Description</h2>
                    <p v-if="story.description" class="prose">{{ story.description }}</p>
                    <p v-else class="row__meta">No description yet.</p>
                </section>
                <section class="card card--paper" aria-label="Acceptance criteria">
                    <h2 class="section-title">Acceptance criteria</h2>
                    <ul v-if="criteria.length" class="prose-list" aria-label="Acceptance criteria">
                        <li v-for="(item, i) in criteria" :key="i">{{ item }}</li>
                    </ul>
                    <p v-else class="row__meta">No criteria yet.</p>
                </section>
                <p class="row__meta" data-story-facts><span class="row__slug">{{ story.slug }}</span> · created {{ created }}</p>
            </section>

            <div v-show="tab === 'comments'" class="stack" role="tabpanel" aria-label="Comments" data-story-panel="comments">
                <StoryComments class="list-page" :slug="slug" :story-slug="storySlug" />
            </div>

            <section v-show="tab === 'requests'" class="card list-page" role="tabpanel" aria-label="Requests" data-story-panel="requests">
                <div class="title-row">
                    <h2 class="section-title">Linked requests</h2>
                    <IconButton v-if="canLink" icon="link" label="Link a request" @click="linking = true" />
                </div>
                <p v-if="!submissionsStore.loaded" class="row__meta">Loading the requests…</p>
                <ul v-else-if="requests.length" class="rows">
                    <li v-for="request in requests" :key="request.id">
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
                <RequestPicker v-if="linking" :story-id="story.id" @linked="linking = false" @close="linking = false" />
            </section>

            <StoryEditDialog v-if="modal === 'edit'" :slug="slug" :story="story" @saved="take" @close="modal = null" />
            <StorySprintPicker v-if="modal === 'sprint'" :slug="slug" :story="story" @saved="take" @close="modal = null" />
            <StoryArchiveDialog v-if="modal === 'archive'" :slug="slug" :story="story" @saved="take" @close="modal = null" />
        </template>
    </section>
</template>

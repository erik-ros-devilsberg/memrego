<script setup>
import RequestPicker from '../../requests/components/RequestPicker.vue';
import StoryAccept from '../../sprints/components/StoryAccept.vue';
import { useSprintsStore } from '../../sprints/stores/sprints.js';
import { useWorkPackagesStore } from '../../sprints/stores/workPackages.js';
import { computed, inject, onMounted, onUnmounted, reactive, watch } from 'vue';
import { shortDate } from '../../../shared/dates.js';
import { DELETED_USER } from '../../../shared/text.js';
import { sprintStatusLabel } from '../../sprints/sprintStatus.js';
import { useStoriesStore } from '../stores/stories.js';
import { isReady, storyPill } from '../storyStatus.js';
import { requestNumber, requestPill } from '../../requests/submissionStatus.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';
import SubmissionDetail from '../../requests/components/SubmissionDetail.vue';
import { closesFold } from '../../../shared/fold.js';
import IconButton from '../../../shared/components/IconButton.vue';
import AppIcon from '../../../shared/components/AppIcon.vue';
import StoryArchiveDialog from '../components/StoryArchiveDialog.vue';
import { sessionRef } from '../../../shared/session.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import CommentThread from '../../comments/components/CommentThread.vue';
import StoryEditDialog from '../components/StoryEditDialog.vue';
import StorySprintPicker from '../components/StorySprintPicker.vue';

// The story page, laid out as the sprint page: the title with its pen, a quiet
// line saying where the story stands (status, sprint), then a
// tab bar with the story's actions and three tabs: Story (description and
// criteria; the page opens here), Comments and Requests. Editing is a modal
// behind the pen. The story's work packages are not here: they belong to its
// sprint and are worked on the sprint page.
const props = defineProps({
    slug: { type: String, required: true },
    storySlug: { type: String, required: true },
});

const storiesStore = useStoriesStore();
storiesStore.open(props.storySlug);

// Opening the story counts as interacting with it: its changed mark goes.
const live = useLiveEventsStore();
live.seen(props.slug, `story:${props.storySlug}`);

// The story is the stories store's row (loaded with the project, kept current
// by its writes and notifications); the page never holds a copy. A story the
// store does not hold yet (a deep link before the list arrives, or one the
// list does not carry) is fetched once, into the store.
const story = computed(() => storiesStore.findBySlug(props.storySlug));

// Opened from the stories list: the previous and next stories on it (each null
// at that end); opened any other way: undefined, and no controls.
const around = computed(() => storiesStore.aroundOnTrail(props.slug, props.storySlug));
const goTo = (storySlug) => storiesStore.follow(props.slug, storiesStore.trail.slugs, storySlug);

// The page's own state: the first fetch, whether the story is out of reach,
// the request picker and a restore on its way.
const state = reactive({
    loading: !story.value,
    noAccess: false,
    linking: false,
    restoring: false,
    marking: false,
});

onMounted(async () => {
    if (story.value) return;
    try {
        await storiesStore.fetchOne(props.storySlug);
    } catch {
        state.noAccess = true;
    } finally {
        state.loading = false;
    }
});

// Only a product owner (or an admin) links requests to a story, and not in an
// archived project: the project row's `can.update` (from the project layout).
const project = inject('project', null);
const canLink = computed(() => project?.value?.can?.update === true);
// A stakeholder sees no sprint (the API sends none): no Sprint fact either.
const seesSprints = computed(() => project?.value?.can?.view_sprints !== false);

// A product owner accepts a ready story here too, as on the sprint page: in a
// running or review sprint, once all its work packages are done. Once
// accepted the button stays, reading Accepted.
// The work packages of that sprint are the work packages store's, loaded once
// and kept current by the project's notifications.
const workPackagesStore = useWorkPackagesStore();
const sprintsStore = useSprintsStore();
const acceptSprint = computed(() => (['in_progress', 'review'].includes(story.value?.sprint?.status) ? story.value.sprint.slug : null));
watch(acceptSprint, (slug) => { if (slug) workPackagesStore.load(props.slug, slug); }, { immediate: true });
const showAccept = computed(() => {
    if (!story.value?.can?.accept || !acceptSprint.value) return false;
    if (story.value.status === 'done') return true;
    // Ready only once that sprint's work packages are held: none held yet is not "none".
    const sprintId = sprintsStore.findBySlug(acceptSprint.value)?.id;
    if (!sprintId || !workPackagesStore.loaded(acceptSprint.value)) return false;
    return isReady(story.value, workPackagesStore.forSprint(sprintId));
});

// The story's requests are the requests store's (loaded with the project), so
// a link, or any change to one of them, shows here without a fetch.
const submissionsStore = useSubmissionsStore();
const requests = computed(() => (story.value ? submissionsStore.forStory(story.value.id) : []));

// A linked request unfolds in its row here, as on the requests page, so reading
// it never leaves the story. The open one is the requests store's `openId` (one
// at a time, its dialogs and lightbox with it); the page starts and ends with
// none open, so it neither inherits nor leaves one for the requests page.
submissionsStore.open(null);
onUnmounted(() => submissionsStore.open(null));

function toggleRequest(id) {
    live.seen(props.slug, `request:${id}`);
    submissionsStore.open(id === submissionsStore.openId ? null : id);
}

// A click on the open request's body (not on a control in it) folds it closed.
function closeRequestOnBody(event) {
    if (closesFold(event)) submissionsStore.open(null);
}

const canEdit = computed(() => story.value?.can?.update === true);
const canArchive = computed(() => story.value?.can?.delete === true);
const archived = computed(() => story.value?.status === 'archived');
const plannable = computed(() => canEdit.value && !['done', 'archived'].includes(story.value?.status));
// A product owner's word that it is ready for implementation; agents plan only from those.
const canMarkReady = computed(() => canEdit.value && ['backlog', 'shaping'].includes(story.value?.status));
const canUnmarkReady = computed(() => canEdit.value && story.value?.status === 'ready');
// The sprint group: the story's sprint, a button named after it that opens it,
// and beside it a button to change it; without a sprint only Add to sprint.
const sprintButton = computed(() => seesSprints.value && story.value?.sprint);
const showSprintGroup = computed(() => sprintButton.value || plannable.value);

const criteria = computed(() => story.value?.acceptance_criteria ?? []);
const created = computed(() =>
    [shortDate(story.value?.created_at), `by ${story.value?.created_by_name ?? DELETED_USER}`]
        .filter(Boolean)
        .join(' '),
);

async function mark(status) {
    state.marking = true;
    storiesStore.fail(null);
    try {
        await storiesStore.update(props.storySlug, { status });
    } catch {
        storiesStore.fail('Could not save the change. Please try again.');
    } finally {
        state.marking = false;
    }
}

async function restore() {
    state.restoring = true;
    storiesStore.fail(null);
    try {
        await storiesStore.update(props.storySlug, { status: 'backlog' });
    } catch {
        storiesStore.fail('Could not restore the story. Please try again.');
    } finally {
        state.restoring = false;
    }
}

// The tabs, with their counts. The comment count is the story row's: every
// comment write returns it, and another member's comment is notified.
// The chosen tab is remembered for the session, on every story.
const tab = sessionRef('story-tab', 'story');
const tabs = computed(() => [
    { key: 'story', label: 'Story' },
    { key: 'comments', label: 'Comments', count: story.value?.comment_count ?? 0 },
    { key: 'requests', label: 'Requests', count: submissionsStore.loaded ? requests.value.length : undefined },
]);
</script>

<template>
    <section class="stack">
        <p v-if="state.loading" class="row__meta">Loading story…</p>

        <div v-else-if="state.noAccess" class="stack stack--tight">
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
                    <IconButton v-if="canEdit" class="page-bar__end" icon="edit" label="Edit story" @click="storiesStore.show('edit')" />
                </div>
                <!-- Its number, then where it stands: status and sprint. -->
                <div class="page-bar" data-story-when>
                    <span class="row__meta">
                        <span class="row__slug">{{ story.slug }}</span> · {{ storyPill(story.status) }}<template v-if="seesSprints"> · <router-link
                            v-if="story.sprint"
                            :to="`/projects/${slug}/sprints/${story.sprint.slug}`"
                        >{{ story.sprint.name }}</router-link><template v-else>Not planned</template></template>
                    </span>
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
                <div v-if="showAccept || canMarkReady || canUnmarkReady || showSprintGroup || canArchive || (archived && canEdit)" class="action-group" data-actions>
                    <StoryAccept
                        v-if="showAccept"
                        :story="story"
                        :definition-of-done="project?.value?.definition_of_done ?? []"
                    />
                    <button v-if="canMarkReady" type="button" class="btn" :disabled="state.marking" @click="mark('ready')">Mark ready</button>
                    <button v-if="canUnmarkReady" type="button" class="btn" :disabled="state.marking" @click="mark('backlog')">Not ready</button>
                    <div v-if="showSprintGroup" class="segmented" data-sprint>
                        <template v-if="sprintButton">
                            <router-link
                                class="btn btn--label"
                                :to="`/projects/${slug}/sprints/${story.sprint.slug}`"
                                :title="story.sprint.name"
                            >{{ story.sprint.name }}</router-link>
                            <IconButton v-if="plannable" icon="link" label="Change sprint" @click="storiesStore.show('sprint')" />
                        </template>
                        <button v-else type="button" class="btn" @click="storiesStore.show('sprint')">Add to sprint</button>
                    </div>
                    <button v-if="canArchive && !archived" type="button" class="btn" @click="storiesStore.show('archive')">Archive</button>
                    <button v-if="archived && canEdit" type="button" class="btn" :disabled="state.restoring" @click="restore">Restore</button>
                </div>
            </div>
            <p v-if="storiesStore.failure" class="field__error list-page" role="alert">{{ storiesStore.failure }}</p>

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
                <p class="row__meta" data-story-facts>created {{ created }}</p>
            </section>

            <div v-show="tab === 'comments'" class="stack" role="tabpanel" aria-label="Comments" data-story-panel="comments">
                <CommentThread class="list-page" :slug="slug" type="story" :owner="storySlug" :version="story.updated_at" />
            </div>

            <section v-show="tab === 'requests'" class="card list-page" role="tabpanel" aria-label="Requests" data-story-panel="requests">
                <div class="title-row">
                    <h2 class="section-title">Linked requests</h2>
                    <IconButton v-if="canLink" icon="link" label="Link a request" @click="state.linking = true" />
                </div>
                <p v-if="!submissionsStore.loaded" class="row__meta">Loading the requests…</p>
                <ul v-else-if="requests.length" class="rows">
                    <li v-for="request in requests" :key="request.id" :class="['fold', { 'fold--open': request.id === submissionsStore.openId }]">
                        <button
                            type="button"
                            class="row row--stack row--link"
                            :class="{ 'row--changed': live.isChanged(slug, `request:${request.id}`) }"
                            :aria-expanded="request.id === submissionsStore.openId ? 'true' : 'false'"
                            data-request
                            @click="toggleRequest(request.id)"
                        >
                            <span class="row__title">{{ request.title }}</span>
                            <span class="row__meta"><span class="row__slug">{{ requestNumber(request) }}</span> · {{ requestPill(request) }}</span>
                        </button>
                        <div v-if="request.id === submissionsStore.openId" class="fold__body" @click="closeRequestOnBody">
                            <SubmissionDetail :key="request.id" :slug="slug" :submission="request" />
                        </div>
                    </li>
                </ul>
                <p v-else class="row__meta">No requests point at this story.</p>
                <RequestPicker v-if="state.linking" :story-id="story.id" @linked="state.linking = false" @close="state.linking = false" />
            </section>

            <!-- Opened from the stories list: step through it without going back. -->
            <nav v-if="around" class="list-foot list-page" aria-label="Previous and next story" data-story-nav>
                <router-link
                    v-if="around.previous"
                    class="btn btn--icon"
                    :to="`/projects/${slug}/stories/${around.previous}`"
                    aria-label="Previous story"
                    title="Previous story"
                    data-previous-story
                    @click="goTo(around.previous)"
                ><AppIcon name="previous" /></router-link>
                <IconButton v-else icon="previous" label="Previous story" disabled data-previous-story />
                <router-link
                    v-if="around.next"
                    class="btn btn--icon"
                    :to="`/projects/${slug}/stories/${around.next}`"
                    aria-label="Next story"
                    title="Next story"
                    data-next-story
                    @click="goTo(around.next)"
                ><AppIcon name="next" /></router-link>
                <IconButton v-else icon="next" label="Next story" disabled data-next-story />
            </nav>

            <StoryEditDialog v-if="storiesStore.dialog === 'edit'" :story="story" />
            <StorySprintPicker v-if="storiesStore.dialog === 'sprint'" :story="story" />
            <StoryArchiveDialog v-if="storiesStore.dialog === 'archive'" :story="story" />
        </template>
    </section>
</template>

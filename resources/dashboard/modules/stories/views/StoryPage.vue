<script setup>
import RequestPicker from '../../requests/components/RequestPicker.vue';
import StoryAccept from '../../sprints/components/StoryAccept.vue';
import { useWorkPackagesStore } from '../../sprints/stores/workPackages.js';
import { computed, inject, onMounted, reactive, watch } from 'vue';
import { shortDate } from '../../../shared/dates.js';
import { sprintStatusLabel } from '../../sprints/sprintStatus.js';
import { useStoriesStore } from '../stores/stories.js';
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
storiesStore.open(props.storySlug);

// Opening the story counts as interacting with it: its changed mark goes.
useLiveEventsStore().seen(props.slug, `story:${props.storySlug}`);

// The story is the stories store's row (loaded with the project, kept current
// by its writes and notifications); the page never holds a copy. A story the
// store does not hold yet (a deep link before the list arrives, or one the
// list does not carry) is fetched once, into the store.
const story = computed(() => storiesStore.findBySlug(props.storySlug));

// The page's own state: the first fetch, whether the story is out of reach,
// the request picker and a restore on its way.
const state = reactive({
    loading: !story.value,
    noAccess: false,
    linking: false,
    restoring: false,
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

// Only a product owner (or an admin) links requests to a story; the API
// refuses anyone else. The role comes from the project layout.
const project = inject('project', null);
const canLink = computed(() => ['product-owner', 'admin'].includes(project?.value?.role));
// A stakeholder sees no sprint (the API sends none): no Sprint fact either.
const seesSprints = computed(() => project?.value?.can?.view_sprints !== false);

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

// The story's requests are the requests store's (loaded with the project), so
// a link, or any change to one of them, shows here without a fetch.
const submissionsStore = useSubmissionsStore();
const requests = computed(() => (story.value ? submissionsStore.forStory(story.value.id) : []));

// Live: a change to this story reaches the page through the stories store, a
// request change through the requests store. A work package change in its
// sprint reloads those, which decide whether it can be accepted.
useLive(props.slug, async (event) => {
    if (event.kind !== 'work_package' || event.sprint !== acceptSprint.value) return;
    try {
        await workPackagesStore.load(props.slug, acceptSprint.value, { silent: true });
    } catch {
        // The next change tries again.
    }
});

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
                <!-- Where it stands (status and sprint), the votes at the far end. -->
                <div class="page-bar" data-story-when>
                    <span class="row__meta">
                        {{ storyPill(story.status) }}<template v-if="seesSprints"> · <router-link
                            v-if="story.sprint"
                            :to="`/projects/${slug}/sprints/${story.sprint.slug}`"
                        >{{ story.sprint.name }}</router-link><template v-else>Not planned</template></template>
                    </span>
                    <VoteControl class="page-bar__end" :story="story" />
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
                    />
                    <button v-if="plannable" type="button" class="btn" @click="storiesStore.show('sprint')">
                        {{ story.sprint ? 'Change sprint' : 'Add to sprint' }}
                    </button>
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
                <p class="row__meta" data-story-facts><span class="row__slug">{{ story.slug }}</span> · created {{ created }}</p>
            </section>

            <div v-show="tab === 'comments'" class="stack" role="tabpanel" aria-label="Comments" data-story-panel="comments">
                <StoryComments class="list-page" :slug="slug" :story-slug="storySlug" />
            </div>

            <section v-show="tab === 'requests'" class="card list-page" role="tabpanel" aria-label="Requests" data-story-panel="requests">
                <div class="title-row">
                    <h2 class="section-title">Linked requests</h2>
                    <IconButton v-if="canLink" icon="link" label="Link a request" @click="state.linking = true" />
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
                <RequestPicker v-if="state.linking" :story-id="story.id" @linked="state.linking = false" @close="state.linking = false" />
            </section>

            <StoryEditDialog v-if="storiesStore.dialog === 'edit'" :story="story" />
            <StorySprintPicker v-if="storiesStore.dialog === 'sprint'" :slug="slug" :story="story" />
            <StoryArchiveDialog v-if="storiesStore.dialog === 'archive'" :story="story" />
        </template>
    </section>
</template>

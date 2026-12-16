<script setup>
import { computed, nextTick, onUnmounted, provide, reactive, useTemplateRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useProjectsStore } from '../stores/projects.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { useSprintsStore } from '../../sprints/stores/sprints.js';
import { useWorkPackagesStore } from '../../sprints/stores/workPackages.js';
import { useMembersStore } from '../../settings/stores/members.js';
import { useRoadmapsStore } from '../../roadmaps/stores/roadmaps.js';
import AppHeader from '../../../shared/components/AppHeader.vue';
import { onChat, useLive } from '../../../shared/live.js';
import { useChatStore } from '../../chat/stores/chat.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { ACTIVE_REQUEST_STATUSES } from '../../requests/submissionStatus.js';
import { ACTIVE_STORY_STATUSES } from '../../stories/storyStatus.js';

// The project layout: the header row (with this project's identity), the project menu, and the page for the
// current menu item rendered below it. The project loads here once, and the
// child pages read it from the projects store.
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const router = useRouter();
const projectsStore = useProjectsStore();

// The layout's own state: whether the project is loading or out of reach,
// which one it is, and how a reactivation is going. The project is read from the store, so a save on the
// Settings page shows up here at once. Tracked by id, not slug: a slug rename
// replaces the store entry before the URL catches up, and a slug lookup would
// briefly find nothing.
const state = reactive({ loading: true, noAccess: false, projectId: null, reactivating: false, reactivateError: null });
const project = computed(() => projectsStore.findById(state.projectId));

// Child pages (Settings) read the loaded project from here.
provide('project', project);

// The project menu, in display order. `path` is relative to the project; each
// route names its menu item in `meta.menu`, which marks the item active. An
// item with `can` shows only when the project's `can` block (from the API)
// allows it: a stakeholder sees no Sprints and no Roadmaps.
const menu = [
    { key: 'dashboard', label: 'Dashboard', path: '' },
    { key: 'requests', label: 'Requests', path: 'requests' },
    { key: 'stories', label: 'Stories', path: 'stories' },
    { key: 'sprints', label: 'Sprints', path: 'sprints', can: 'view_sprints' },
    { key: 'roadmaps', label: 'Roadmaps', path: 'roadmaps', can: 'view_roadmaps' },
    { key: 'settings', label: 'Settings', path: 'settings' },
];

const shown = (item) => !item.can || project.value?.can?.[item.can] === true;

// Requests, Stories, Sprints and Roadmaps count the items changed by someone
// else (live.js) not interacted with yet; at 0 the pill goes. Requests and
// stories count only what their list shows by default (active); one not
// loaded yet counts. Sprints and roadmaps show every item.
const liveEvents = useLiveEventsStore();
const listedIn = (status, active) => !status || active.includes(status);
const LISTED = {
    requests: (id) => listedIn(useSubmissionsStore().find(Number(id))?.status, ACTIVE_REQUEST_STATUSES),
    stories: (slug) => listedIn(useStoriesStore().findBySlug(slug)?.status, ACTIVE_STORY_STATUSES),
};
const pill = (item) => (['requests', 'stories', 'sprints', 'roadmaps'].includes(item.key) ? liveEvents.count(props.slug, item.key, LISTED[item.key]) : 0);
const visibleMenu = computed(() => menu.filter(shown));

const activeMenu = computed(() => route.meta.menu);

// A hidden page opened by URL goes to the project dashboard instead, before
// the page mounts (so it never fetches what the API would refuse).
const pageHidden = computed(() => {
    const item = menu.find((m) => m.key === activeMenu.value);
    return !!project.value && !!item && !shown(item);
});
watch(pageHidden, (hidden) => {
    if (hidden) router.replace(`/projects/${props.slug}`);
}, { immediate: true });

// On a phone the menu scrolls sideways: keep the active item in view.
const menuNav = useTemplateRef('menuNav');
watch([activeMenu, menuNav], async () => {
    await nextTick();
    menuNav.value?.querySelector('[aria-current="page"]')?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
}, { immediate: true });

// An archived project is read only; whoever may reactivates it from here.
const archived = computed(() => project.value?.status === 'archived');

async function reactivate() {
    state.reactivating = true;
    state.reactivateError = null;
    try {
        await projectsStore.update(props.slug, { status: 'active' });
    } catch {
        state.reactivateError = 'Could not reactivate the project. Please try again.';
    } finally {
        state.reactivating = false;
    }
}

function linkTo(item) {
    return item.path ? `/projects/${props.slug}/${item.path}` : `/projects/${props.slug}`;
}

async function load() {
    state.noAccess = false;
    // Use the project already in the store (e.g. from the Overview list, or
    // just renamed on Settings); only hit the API on a cold deep-link.
    const cached = projectsStore.find(props.slug);
    if (cached) {
        state.projectId = cached.id;
        state.loading = false;
        return;
    }
    state.loading = true;
    try {
        state.projectId = (await projectsStore.fetchOne(props.slug)).id;
    } catch {
        // The API returns 404 for non-visible projects (don't leak existence);
        // 403 may also surface. Any failure gets the same friendly fallback.
        state.noAccess = true;
    } finally {
        state.loading = false;
    }
}

// Re-run when the slug changes (a rename on Settings), not only on mount.
watch(() => props.slug, load, { immediate: true });

// Selecting a project loads its data once, side by side: the requests, the
// stories and (for who may see them) the sprints and the roadmaps, then the running sprint's
// work packages, which the dashboard's progress reads. The pages read these
// stores, so moving between them fetches nothing; the stores skip what they
// already hold.
const submissionsStore = useSubmissionsStore();
const storiesStore = useStoriesStore();
const sprintsStore = useSprintsStore();
const workPackagesStore = useWorkPackagesStore();
const membersStore = useMembersStore();
const roadmapsStore = useRoadmapsStore();
const chatStore = useChatStore();
watch(() => (state.noAccess ? null : project.value), (loaded) => {
    if (!loaded) return;
    submissionsStore.load(loaded.slug);
    storiesStore.load(loaded.slug);
    chatStore.load(loaded.slug);
    if (loaded.can?.view_sprints) sprintsStore.load(loaded.slug);
    if (loaded.can?.view_roadmaps) roadmapsStore.load(loaded.slug);
}, { immediate: true });
watch(() => (sprintsStore.project === props.slug ? sprintsStore.running?.slug : null), (running) => {
    if (running) workPackagesStore.load(props.slug, running);
}, { immediate: true });

// The project's chat changes on its own event (never the event feed): the chat
// store takes it, and reloads after a dropped connection.
onUnmounted(onChat((event) => chatStore.take(event)));

// Live: one notification per call, listing what it changed (live.js). Each
// changed sprint, request, story, roadmap or milestone goes to its store, in order: the first one
// is fetched with what moved along with it (a sprint brings its stories and
// their requests, a story its requests, a work package its sprint row), so a later
// one already held at that version is not fetched again; a deleted one is
// removed. A change to the project reloads the roster when it is held (members
// are part of the project). After a dropped connection everything reloads
// once, the work packages of each sprint and the roster held too.
// Every store again, silently: after a dropped connection, and when the
// project is archived or reactivated (every row's `can` block follows it).
function reloadAll(loaded) {
    submissionsStore.load(loaded.slug, { silent: true });
    if (membersStore.project === loaded.slug && membersStore.loaded) membersStore.load(loaded.slug, { silent: true });
    storiesStore.load(loaded.slug, { silent: true });
    if (loaded.can?.view_roadmaps) roadmapsStore.load(loaded.slug, { silent: true });
    if (loaded.can?.view_sprints) {
        sprintsStore.load(loaded.slug, { silent: true });
        Object.keys(workPackagesStore.loads)
            .filter((sprintSlug) => workPackagesStore.loaded(sprintSlug))
            .forEach((sprintSlug) => workPackagesStore.load(loaded.slug, sprintSlug, { silent: true }));
    }
}

watch(() => project.value?.status, (now, before) => {
    if (before && now && now !== before && !state.noAccess) reloadAll(project.value);
});

useLive(props.slug, async (event) => {
    const loaded = project.value;
    if (!loaded || state.noAccess) return;
    if (event.resync) {
        reloadAll(loaded);
        return;
    }
    for (const change of event.changes) {
        if (change.type === 'request') await submissionsStore.take(event.project, change);
        else if (change.type === 'story') await storiesStore.take(event.project, change);
        else if (change.type === 'sprint') await sprintsStore.take(event.project, change);
        else if (change.type === 'work_package') await workPackagesStore.take(event.project, change);
        else if (change.type === 'roadmap' || change.type === 'milestone') await roadmapsStore.take(event.project, change);
        // Members are part of the project: its change may be one of them.
        else if (change.type === 'project' && membersStore.project === loaded.slug && membersStore.loaded) await membersStore.load(loaded.slug, { silent: true });
    }
});
</script>

<template>
    <section class="project-detail">
        <!-- The header row shows on every state; the identity only once the
             project has loaded and is visible. -->
        <!-- The viewer's own role on this project goes to the account menu, so
             read-only surfaces (settings, backlog) are self-explanatory. -->
        <AppHeader :role="!state.loading && !state.noAccess ? project?.role ?? null : null">
            <!-- The switcher shows the project's name, so the page heading is
                 for screen readers only; the menu sits in the header row. -->
            <template v-if="!state.loading && !state.noAccess && project">
                <h1 class="visually-hidden">{{ project.name }}</h1>
                <nav ref="menuNav" class="tabs tabs--header" aria-label="Project">
                    <router-link
                        v-for="item in visibleMenu"
                        :key="item.key"
                        :data-menu="item.key"
                        :to="linkTo(item)"
                        class="tabs__tab"
                        :class="{ 'tabs__tab--active': activeMenu === item.key }"
                        :aria-current="activeMenu === item.key ? 'page' : null"
                    >{{ item.label }}<span v-if="pill(item)" class="badge badge--count">{{ pill(item) }}</span></router-link>
                </nav>
            </template>
        </AppHeader>

        <p v-if="state.loading" class="row__meta">Loading project…</p>

        <div v-else-if="state.noAccess || !project" class="stack stack--tight">
            <h1 class="card__title">No access</h1>
            <p class="row__meta">You don't have access to this project, or it doesn't exist.</p>
        </div>

        <template v-else-if="!pageHidden">
            <div v-if="archived" class="page-bar" data-archived>
                <span class="badge">Archived</span>
                <span class="row__meta">This project is archived and read only.</span>
                <button
                    v-if="project.can?.reactivate"
                    type="button"
                    class="btn page-bar__end"
                    :disabled="state.reactivating"
                    @click="reactivate"
                    data-action="reactivate"
                >Reactivate</button>
            </div>
            <p v-if="state.reactivateError" class="field__error" role="alert">{{ state.reactivateError }}</p>
            <!-- Keyed by path so moving between two stories (or sprints) remounts
                 the page and loads the new record. -->
            <router-view :key="$route.path" />
        </template>
    </section>
</template>

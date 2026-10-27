<script setup>
import { computed, reactive } from 'vue';
import { useSprintsStore } from '../stores/sprints.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { isReady, storyNumber, storyProgress } from '../../stories/storyStatus.js';
import { listItems } from '../../../shared/text.js';
import IconButton from '../../../shared/components/IconButton.vue';
import { sessionRef } from '../../../shared/session.js';
import StoryAccept from './StoryAccept.vue';
import WorkPackageDialog from './WorkPackageDialog.vue';
import WorkPackageRow from './WorkPackageRow.vue';

// The sprint backlog: each story of the sprint with its progress, folded to
// its title; opening one (its head) shows the work packages that deliver it
// and closes the one open before. Each story has two tabs: its details, the description and
// criteria read-only (a story is edited on its own page), and its work packages
// (selected at first, ending in an add row).
// Work packages without a story get their own group. A story whose work
// packages are all done is ready: the product owner accepts it here, through
// the Definition of Done check. Each work package is a WorkPackageRow (claim,
// status, delete as its `can` allows); its title opens the WorkPackageDialog,
// where it is read and edited, and an add opens the same dialog empty. A
// group's work packages are paged here, ten at a time. The work packages are
// the work packages store's, loaded by the sprint page.
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
    stories: { type: Array, default: () => [] },
    // The viewer may accept stories in this sprint (a product owner, and the sprint is running).
    canAccept: { type: Boolean, default: false },
    definitionOfDone: { type: Array, default: () => [] },
    // A proposed sprint: work packages may still move between stories.
    planning: { type: Boolean, default: false },
});

const workPackagesStore = useWorkPackagesStore();
const sprintsStore = useSprintsStore();
const items = computed(() => workPackagesStore.forSprint(sprintsStore.findBySlug(props.sprintSlug)?.id));
const load = computed(() => workPackagesStore.loads[props.sprintSlug]);
const canCreate = computed(() => !!workPackagesStore.canCreate[props.sprintSlug]);

function progress(items) {
    const done = items.filter((w) => w.status === 'done').length;
    return { done, total: items.length };
}

const groups = computed(() => {
    const linked = props.stories.map((story) => {
        const packages = items.value.filter((w) => w.story?.slug === story.slug);
        return { key: story.slug, story, title: story.title, packages, ...progress(packages) };
    });
    const known = new Set(props.stories.map((s) => s.slug));
    const loose = items.value.filter((w) => !w.story || !known.has(w.story.slug));
    return loose.length
        ? [...linked, { key: '', story: null, title: 'Not linked to a story', packages: loose, ...progress(loose) }]
        : linked;
});

const totals = computed(() => progress(items.value));

// A work package changed by someone else (live.js) tints its story's head
// while the fold is closed; open, the mark is on the work package itself until
// its row is clicked (its own look is still to be designed).
const live = useLiveEventsStore();
const changedWork = (group) => !isOpen(group) && !!group.story && live.storyHasChangedWork(props.slug, group.key);

const acceptable = (group) => props.canAccept && !!group.story && isReady(group.story, items.value);
// An accepted story keeps its button, reading Accepted, in place of its pill.
const accepted = (group) => props.canAccept && group.story?.status === 'done';

// The one story open at a time (its key), or null: all folded at first. It is
// remembered for the session per sprint, so Details and back keep it.
const openKey = sessionRef(`sprint-open-story:${props.slug}/${props.sprintSlug}`, null);
const isOpen = (group) => openKey.value === group.key;
// The head opens and closes its story; Accept (or any other control) inside it
// does its own thing.
function toggle(group, event) {
    if (event.target.closest('button, a, input, select, textarea') && event.target !== event.currentTarget) return;
    openKey.value = isOpen(group) ? null : group.key;
}

// The backlog's own state: which stories show their Details tab instead of
// their work packages (by key), and the page each group shows (by key, from 1).
const state = reactive({ details: {}, pages: {} });

const showsDetails = (group) => !!state.details[group.key];
function showTab(group, details) {
    state.details[group.key] = details;
}

// A group's work packages, a page at a time. A page left empty (its last work
// package went) falls back to the last page there is.
const PER_PAGE = 10;
const lastPage = (group) => Math.max(1, Math.ceil(group.packages.length / PER_PAGE));
const page = (group) => Math.min(state.pages[group.key] ?? 1, lastPage(group));
const paged = (group) => group.packages.slice((page(group) - 1) * PER_PAGE, page(group) * PER_PAGE);
function range(group) {
    const first = (page(group) - 1) * PER_PAGE + 1;
    return `${first}–${first + paged(group).length - 1} of ${group.packages.length}`;
}
function turn(group, to) {
    state.pages[group.key] = to;
}

// Add opens the work package dialog empty, linked to the group's story (none from the top).
function startAdd(story) {
    workPackagesStore.show({ id: null, story: story?.slug ?? null });
}
</script>

<template>
    <section class="card list-page" aria-label="Sprint backlog" data-backlog>
        <div class="title-row">
            <h2 class="section-title">
                Sprint backlog<template v-if="totals.total"> · {{ totals.done }} of {{ totals.total }} work packages done</template>
            </h2>
            <IconButton v-if="canCreate" icon="add" label="Add a work package" @click="startAdd(null)" />
        </div>
        <p v-if="load === 'loading'" class="row__meta">Loading work packages…</p>
        <p v-else-if="load === 'failed'" class="field__error">Could not load work packages.</p>
        <p v-else-if="groups.length === 0" class="row__meta">No stories or work packages yet.</p>

        <article
            v-for="group in groups"
            :key="group.key"
            :class="['fold', { 'fold--open': isOpen(group) }]"
            data-story-group
        >
            <!-- The head is the story and where it stands, and opens it: nothing to edit here. -->
            <header
                :class="['row', 'row--link', { 'row--ready': acceptable(group), 'row--changed': changedWork(group) }]"
                tabindex="0"
                :aria-expanded="isOpen(group) ? 'true' : 'false'"
                data-story-head
                @click="toggle(group, $event)"
                @keydown.enter.self.prevent="toggle(group, $event)"
                @keydown.space.self.prevent="toggle(group, $event)"
            >
                <span v-if="group.story" class="row__slug" data-story-number>{{ storyNumber(group.story.slug) }}</span>
                <span class="row__main">{{ group.title }}</span>
                <StoryAccept
                    v-if="acceptable(group) || accepted(group)"
                    :story="group.story"
                    :definition-of-done="definitionOfDone"
                />
                <!-- The status is always last and the same width, so the pills line up. -->
                <template v-if="group.story">
                    <span v-if="!accepted(group)" class="badge badge--fixed">{{ storyProgress(group.story, items) }}</span>
                </template>
                <span v-else class="badge badge--fixed">{{ group.done }} of {{ group.total }} done</span>
            </header>

            <div v-show="isOpen(group)" class="fold__body">
                <!-- Two tabs: the story's details, then its work packages (selected at
                     first, where the sprint is worked). -->
                <nav class="tabs" role="tablist" :aria-label="`${group.title}: work packages or details`">
                    <button
                        v-if="group.story"
                        type="button"
                        role="tab"
                        :class="['tabs__tab', { 'tabs__tab--active': showsDetails(group) }]"
                        :aria-selected="showsDetails(group) ? 'true' : 'false'"
                        @click="showTab(group, true)"
                    >Details</button>
                    <button
                        type="button"
                        role="tab"
                        :class="['tabs__tab', { 'tabs__tab--active': !showsDetails(group) }]"
                        :aria-selected="showsDetails(group) ? 'false' : 'true'"
                        @click="showTab(group, false)"
                    >Work packages {{ group.packages.length }}</button>
                </nav>

                <!-- Description and criteria, read-only: the story is edited on its own page. -->
                <div v-if="group.story && showsDetails(group)" class="stack stack--tight" role="tabpanel">
                    <h4 class="section-title">Description</h4>
                    <p v-if="group.story.description" class="prose">{{ group.story.description }}</p>
                    <p v-else class="row__meta">No description yet.</p>

                    <h4 class="section-title">Acceptance criteria</h4>
                    <ul v-if="group.story.acceptance_criteria" class="prose-list" data-criteria>
                        <li v-for="(item, index) in listItems(group.story.acceptance_criteria)" :key="index">{{ item }}</li>
                    </ul>
                    <p v-else class="row__meta">No criteria yet.</p>

                    <div class="action-group">
                        <router-link class="btn" :to="`/projects/${slug}/stories/${group.story.slug}`">Open story</router-link>
                    </div>
                </div>

                <!-- The work packages, a page at a time, ending in an add row that opens the dialog. -->
                <div v-else role="tabpanel">
                    <ul v-if="group.packages.length || canCreate" class="rows rows--plain">
                        <WorkPackageRow
                            v-for="wp in paged(group)"
                            :key="wp.id"
                            @click="live.seen(slug, `wp:${wp.id}`)"
                            :sprint-slug="sprintSlug"
                            :work-package="wp"
                            :stories="stories"
                            :planning="planning"
                        />
                        <li v-if="canCreate">
                            <!-- A quiet placeholder for the next work package, not a call to action. -->
                            <button type="button" class="row row--link" data-add-row @click="startAdd(group.story)">
                                <span class="row__meta">Add a work package</span>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="row__meta">No work packages yet.</p>
                    <div v-if="lastPage(group) > 1" class="list-foot">
                        <span class="row__meta">{{ range(group) }}</span>
                        <div class="page-bar">
                            <IconButton v-if="page(group) > 1" icon="previous" label="Previous page" @click="turn(group, page(group) - 1)" />
                            <IconButton v-if="page(group) < lastPage(group)" icon="next" label="Next page" @click="turn(group, page(group) + 1)" />
                        </div>
                    </div>
                </div>
            </div>
        </article>

        <WorkPackageDialog v-if="workPackagesStore.dialog" :slug="slug" :sprint-slug="sprintSlug" :stories="stories" />
    </section>
</template>

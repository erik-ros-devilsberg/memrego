<script setup>
import { computed, reactive } from 'vue';
import { useSprintsStore } from '../stores/sprints.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { isReady, storyProgress } from '../../stories/storyStatus.js';
import { listItems } from '../../../shared/text.js';
import IconButton from '../../../shared/components/IconButton.vue';
import { sessionRef } from '../../../shared/session.js';
import StoryAccept from './StoryAccept.vue';
import WorkPackageRow from './WorkPackageRow.vue';

// The sprint backlog: each story of the sprint with its progress, folded to
// its title; opening one (its head) shows the work packages that deliver it
// and closes the one open before. Each story has two tabs: its details, the description and
// criteria read-only (a story is edited on its own page), and its work packages
// (selected at first, ending in an add row).
// Work packages without a story get their own group. A story whose work
// packages are all done is ready: the product owner accepts it here, through
// the Definition of Done check. Each work package is a WorkPackageRow (edit,
// claim, status, delete as its `can` allows). The work packages are the work
// packages store's, loaded by the sprint page.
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
// their work packages (by key), and the work package being added: to which
// group ('top' from the top form), its draft, the story picked in the top form
// ('' = not linked) and how the last add went.
const state = reactive({ details: {}, adding: null, draft: '', topStory: '', addError: null });

const showsDetails = (group) => !!state.details[group.key];
function showTab(group, details) {
    state.details[group.key] = details;
}

function startAdd(group) {
    state.draft = '';
    state.topStory = '';
    state.addError = null;
    state.adding = group.key;
}

async function add(group) {
    state.addError = null;
    try {
        await workPackagesStore.create(props.sprintSlug, { text: state.draft.trim(), story: group.story?.slug ?? null });
        state.adding = null;
    } catch {
        state.addError = 'Could not add the work package. Please try again.';
    }
}
</script>

<template>
    <section class="card list-page" aria-label="Sprint backlog" data-backlog>
        <div class="title-row">
            <h2 class="section-title">
                Sprint backlog<template v-if="totals.total"> · {{ totals.done }} of {{ totals.total }} work packages done</template>
            </h2>
            <IconButton v-if="canCreate && state.adding !== 'top'" icon="add" label="Add a work package" @click="startAdd({ key: 'top' })" />
        </div>
        <!-- Add from the top, without opening a story: linked to one or loose. -->
        <form v-if="state.adding === 'top'" class="inline-form" data-add-top @submit.prevent="add({ story: state.topStory ? { slug: state.topStory } : null })">
            <input
                v-model="state.draft"
                class="field__input field__input--compact"
                name="new-work-package"
                placeholder="What needs doing"
                aria-label="New work package"
                required
            />
            <select v-model="state.topStory" class="field__select field__select--compact" name="story" aria-label="Story">
                <option value="">Not linked to a story</option>
                <option v-for="story in stories" :key="story.slug" :value="story.slug">{{ story.title }}</option>
            </select>
            <div class="segmented">
                <button type="button" class="btn" @click="state.adding = null">Cancel</button>
                <button type="submit" class="btn btn--primary" :disabled="!state.draft.trim()">Add</button>
            </div>
            <p v-if="state.addError" class="field__error" role="alert">{{ state.addError }}</p>
        </form>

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

                <!-- The work packages, ending in an add row that turns into the input. -->
                <div v-else role="tabpanel">
                    <ul v-if="group.packages.length || canCreate" class="rows rows--plain">
                        <WorkPackageRow
                            v-for="wp in group.packages"
                            :key="wp.id"
                            @click="live.seen(slug, `wp:${wp.id}`)"
                            :sprint-slug="sprintSlug"
                            :work-package="wp"
                            :stories="stories"
                            :planning="planning"
                        />
                        <li v-if="canCreate">
                            <form v-if="state.adding === group.key" class="inline-form" data-add @submit.prevent="add(group)">
                                <input
                                    v-model="state.draft"
                                    class="field__input field__input--compact"
                                    name="new-work-package"
                                    placeholder="What needs doing"
                                    aria-label="New work package"
                                    required
                                />
                                <div class="segmented">
                                    <button type="button" class="btn" @click="state.adding = null">Cancel</button>
                                    <button type="submit" class="btn btn--primary" :disabled="!state.draft.trim()">Add</button>
                                </div>
                                <p v-if="state.addError" class="field__error" role="alert">{{ state.addError }}</p>
                            </form>
                            <!-- A quiet placeholder for the next work package, not a call to action. -->
                            <button v-else type="button" class="row row--link" data-add-row @click="startAdd(group)">
                                <span class="row__meta">Add a work package</span>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="row__meta">No work packages yet.</p>
                </div>
            </div>
        </article>
    </section>
</template>

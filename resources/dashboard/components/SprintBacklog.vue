<script setup>
import { computed, onMounted, ref } from 'vue';
import { closesFold } from '../fold.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { isReady, storyPill } from '../storyStatus.js';
import { listItems } from '../text.js';
import IconButton from './IconButton.vue';
import StoryAccept from './StoryAccept.vue';
import WorkPackageRow from './WorkPackageRow.vue';

// The sprint backlog: each story of the sprint with its progress, folding open
// in place (description, criteria and the work packages that deliver it), so
// working the sprint never leaves the page. Work packages without a story get
// their own group, always open. A story whose work packages are all done is
// ready: the product owner accepts it here, through the Definition of Done
// check. Each work package is a WorkPackageRow (edit, claim, status, delete as
// its `can` allows); a developer or product owner adds one to the open story.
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

const emit = defineEmits(['accepted']);

const workPackagesStore = useWorkPackagesStore();
const bucket = workPackagesStore.for(props.slug, props.sprintSlug);

onMounted(() => workPackagesStore.load(props.slug, props.sprintSlug));

function progress(items) {
    const done = items.filter((w) => w.status === 'done').length;
    return { done, total: items.length };
}

const groups = computed(() => {
    const items = bucket.items;
    const linked = props.stories.map((story) => {
        const packages = items.filter((w) => w.story?.slug === story.slug);
        return { key: story.slug, story, title: story.title, packages, ...progress(packages) };
    });
    const known = new Set(props.stories.map((s) => s.slug));
    const loose = items.filter((w) => !w.story || !known.has(w.story.slug));
    return loose.length
        ? [...linked, { key: '', story: null, title: 'Not linked to a story', packages: loose, ...progress(loose) }]
        : linked;
});

const totals = computed(() => progress(bucket.items));

const acceptable = (group) => props.canAccept && !!group.story && isReady(group.story, bucket.items);

// One story open at a time; the loose group has no story and is always open.
const openSlug = ref(null);
const isOpen = (group) => !group.story || group.story.slug === openSlug.value;

function toggle(group) {
    openSlug.value = openSlug.value === group.story.slug ? null : group.story.slug;
}

function closeOnBody(group, event) {
    if (group.story && closesFold(event)) openSlug.value = null;
}

// Adding a work package to a group (a story, or none for the loose group).
const adding = ref(null);
const draft = ref('');
const addError = ref(null);

function startAdd(group) {
    draft.value = '';
    addError.value = null;
    adding.value = group.key;
}

async function add(group) {
    addError.value = null;
    try {
        await workPackagesStore.create(props.slug, props.sprintSlug, { text: draft.value.trim(), story: group.story?.slug ?? null });
        adding.value = null;
    } catch {
        addError.value = 'Could not add the work package. Please try again.';
    }
}
</script>

<template>
    <section class="card sprint-backlog" aria-label="Sprint backlog">
        <h2 class="project-detail__section-title">
            Sprint backlog<template v-if="totals.total"> · {{ totals.done }} of {{ totals.total }} work packages done</template>
        </h2>

        <p v-if="bucket.loading" class="row__meta">Loading work packages…</p>
        <p v-else-if="bucket.error" class="field__error">Could not load work packages.</p>
        <p v-else-if="groups.length === 0" class="row__meta">No stories or work packages yet.</p>

        <article
            v-for="group in groups"
            :key="group.key"
            :class="['sprint-backlog__story', 'fold', {
                'fold--open': isOpen(group),
                'sprint-backlog__story--ready': acceptable(group),
            }]"
        >
            <header class="row sprint-backlog__head">
                <button
                    v-if="group.story"
                    type="button"
                    class="row__title sprint-backlog__title"
                    :aria-expanded="isOpen(group) ? 'true' : 'false'"
                    @click="toggle(group)"
                >{{ group.title }}</button>
                <span v-else class="row__title sprint-backlog__title">{{ group.title }}</span>
                <StoryAccept
                    v-if="acceptable(group)"
                    :slug="slug"
                    :story="group.story"
                    :definition-of-done="definitionOfDone"
                    @accepted="emit('accepted', $event)"
                />
                <!-- The status is always last and the same width, so the pills line up. -->
                <span v-if="group.story?.status === 'done'" class="badge badge--fixed">{{ storyPill('done') }}</span>
                <span v-else-if="group.total" class="badge badge--fixed">{{ group.done }} of {{ group.total }} done</span>
                <span v-else class="badge badge--fixed">No work packages</span>
            </header>

            <div v-if="isOpen(group)" class="fold__body" @click="closeOnBody(group, $event)">
                <p v-if="group.story?.description" class="prose">{{ group.story.description }}</p>
                <ul v-if="group.story?.acceptance_criteria" class="prose-list sprint-backlog__criteria">
                    <li v-for="(item, index) in listItems(group.story.acceptance_criteria)" :key="index">{{ item }}</li>
                </ul>
                <h4 class="project-detail__section-title sprint-backlog__packages-title">Work packages</h4>
                <ul v-if="group.packages.length" class="rows rows--plain">
                    <WorkPackageRow
                        v-for="wp in group.packages"
                        :key="wp.id"
                        :slug="slug"
                        :sprint-slug="sprintSlug"
                        :work-package="wp"
                        :stories="stories"
                        :planning="planning"
                    />
                </ul>
                <p v-else class="row__meta">No work packages yet.</p>
                <form v-if="adding === group.key" class="sprint-backlog__add" @submit.prevent="add(group)">
                    <input
                        v-model="draft"
                        class="field__input field__input--compact"
                        name="new-work-package"
                        placeholder="What needs doing"
                        aria-label="New work package"
                        required
                    />
                    <div class="segmented">
                        <button type="button" class="btn" @click="adding = null">Cancel</button>
                        <button type="submit" class="btn btn--primary" :disabled="!draft.trim()">Add</button>
                    </div>
                    <p v-if="addError" class="field__error" role="alert">{{ addError }}</p>
                </form>
                <div v-if="adding !== group.key && (bucket.canCreate || group.story)" class="action-group">
                    <div class="segmented">
                        <IconButton
                            v-if="bucket.canCreate"
                            icon="add"
                            :label="`Add a work package to ${group.title}`"
                            @click="startAdd(group)"
                        />
                        <router-link v-if="group.story" class="btn" :to="`/projects/${slug}/stories/${group.story.slug}`">Open story</router-link>
                    </div>
                </div>
            </div>
        </article>
    </section>
</template>

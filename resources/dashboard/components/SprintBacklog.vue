<script setup>
import { computed, onMounted, ref } from 'vue';
import { useStoriesStore } from '../stores/stories.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { storyPill } from '../storyStatus.js';
import AcceptStoryDialog from './AcceptStoryDialog.vue';

// The sprint backlog: each story of the sprint with the work packages that
// deliver it, and its progress. Work packages without a story get their own
// group. A story whose work packages are all done is ready: the product owner
// accepts it here, through the Definition of Done check.
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
    stories: { type: Array, default: () => [] },
    // The viewer may accept stories in this sprint (a product owner, and the sprint is running).
    canAccept: { type: Boolean, default: false },
    definitionOfDone: { type: Array, default: () => [] },
});

const emit = defineEmits(['accepted']);

const workPackagesStore = useWorkPackagesStore();
const storiesStore = useStoriesStore();
const bucket = workPackagesStore.for(props.slug, props.sprintSlug);

onMounted(() => workPackagesStore.load(props.slug, props.sprintSlug));

const STATUS_LABELS = { open: 'Open', in_progress: 'In progress', done: 'Done' };

function progress(items) {
    const done = items.filter((w) => w.status === 'done').length;
    return { done, total: items.length, ready: done === items.length };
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

const acceptable = (group) => props.canAccept && group.story?.status === 'in_sprint' && group.ready;

const error = ref(null);

async function changeStory(workPackage, event) {
    error.value = null;
    const select = event.target;
    try {
        await workPackagesStore.update(props.slug, props.sprintSlug, workPackage.id, { story: select.value || null });
    } catch {
        error.value = 'Could not change the story. Please try again.';
        select.value = workPackage.story?.slug ?? '';
    }
}

const accepting = ref(null);
const acceptError = ref(null);
const busy = ref(false);

function startAccept(story) {
    acceptError.value = null;
    accepting.value = story;
}

async function accept() {
    busy.value = true;
    acceptError.value = null;
    try {
        const accepted = await storiesStore.accept(props.slug, accepting.value.slug);
        emit('accepted', accepted);
        accepting.value = null;
    } catch {
        acceptError.value = 'Could not accept the story. Please try again.';
    } finally {
        busy.value = false;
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
        <p v-if="error" class="field__error" role="alert">{{ error }}</p>

        <article
            v-for="group in groups"
            :key="group.key"
            :class="['sprint-backlog__story', { 'sprint-backlog__story--ready': acceptable(group) }]"
        >
            <header class="sprint-backlog__head">
                <router-link
                    v-if="group.story"
                    class="row__title sprint-backlog__title"
                    :to="`/projects/${slug}/stories/${group.story.slug}`"
                >{{ group.title }}</router-link>
                <span v-else class="row__title sprint-backlog__title">{{ group.title }}</span>
                <button
                    v-if="acceptable(group)"
                    type="button"
                    class="btn btn--primary"
                    @click="startAccept(group.story)"
                >Accept</button>
                <!-- The status is always last and the same width, so the pills line up. -->
                <span v-if="group.story?.status === 'done'" class="badge badge--fixed">{{ storyPill('done') }}</span>
                <span v-else-if="group.total" class="badge badge--fixed">{{ group.done }} of {{ group.total }} done</span>
                <span v-else class="badge badge--fixed">No work packages</span>
            </header>

            <ul v-if="group.packages.length" class="rows rows--plain">
                <li v-for="wp in group.packages" :key="wp.id" class="row sprint-backlog__package">
                    <span class="row__main">
                        <span class="sprint-backlog__text">{{ wp.text }}</span>
                        <span class="row__meta">{{ STATUS_LABELS[wp.status] ?? wp.status }} · {{ wp.assignee?.name ?? 'Unassigned' }}</span>
                    </span>
                    <select
                        v-if="wp.can?.update"
                        class="field__select field__select--compact"
                        name="story"
                        :value="wp.story?.slug ?? ''"
                        :aria-label="`Story for ${wp.text}`"
                        @change="changeStory(wp, $event)"
                    >
                        <option value="">No story</option>
                        <option v-for="s in stories" :key="s.slug" :value="s.slug">{{ s.title }}</option>
                    </select>
                </li>
            </ul>
        </article>

        <AcceptStoryDialog
            v-if="accepting"
            :story="accepting"
            :items="definitionOfDone"
            :busy="busy"
            :error="acceptError"
            @confirm="accept"
            @cancel="accepting = null"
        />
    </section>
</template>

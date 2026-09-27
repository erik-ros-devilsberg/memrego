<script setup>
import { computed, onMounted, ref } from 'vue';
import { useWorkPackagesStore } from '../stores/workPackages.js';

// A sprint's work packages as a board: one column per status (open, in progress,
// done), each card carrying the assignee and the story it delivers. The story link
// is editable here (for whoever may edit the package); claiming and status moves
// stay with the agents for now.
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
    // The sprint's stories: the only ones a work package may link to.
    stories: { type: Array, default: () => [] },
});

const store = useWorkPackagesStore();
const bucket = store.for(props.slug, props.sprintSlug);
const error = ref(null);

onMounted(() => store.load(props.slug, props.sprintSlug));

const COLUMNS = [
    { status: 'open', title: 'Open' },
    { status: 'in_progress', title: 'In progress' },
    { status: 'done', title: 'Done' },
];

const columns = computed(() => COLUMNS.map((c) => ({
    ...c,
    items: bucket.items.filter((w) => w.status === c.status),
})));

async function changeStory(workPackage, event) {
    error.value = null;
    const select = event.target;
    try {
        await store.update(props.slug, props.sprintSlug, workPackage.id, { story: select.value || null });
    } catch {
        error.value = 'Could not change the story. Please try again.';
        select.value = workPackage.story?.slug ?? '';
    }
}
</script>

<template>
    <div class="work-packages">
        <p v-if="bucket.loading" class="sprint-detail__muted">Loading work packages…</p>
        <p v-else-if="bucket.error" class="field__error">Could not load work packages.</p>
        <p v-else-if="bucket.items.length === 0" class="sprint-detail__muted">No work packages yet.</p>
        <template v-else>
            <p v-if="error" class="field__error">{{ error }}</p>
            <div class="board">
                <section v-for="column in columns" :key="column.status" class="board__column">
                    <h3 class="board__title">
                        {{ column.title }} <span class="board__count">{{ column.items.length }}</span>
                    </h3>
                    <p v-if="column.items.length === 0" class="sprint-detail__muted">Nothing here.</p>
                    <article v-for="wp in column.items" :key="wp.id" class="card work-package">
                        <p class="work-package__text">{{ wp.text }}</p>
                        <p class="card__meta">{{ wp.assignee?.name ?? 'Unassigned' }}</p>
                        <select
                            v-if="wp.can?.update"
                            class="field__select work-package__story"
                            name="story"
                            :value="wp.story?.slug ?? ''"
                            :aria-label="`Story for ${wp.text}`"
                            @change="changeStory(wp, $event)"
                        >
                            <option value="">No story</option>
                            <option v-for="s in stories" :key="s.slug" :value="s.slug">{{ s.title }}</option>
                        </select>
                        <p v-else-if="wp.story" class="card__meta">{{ wp.story.title }}</p>
                    </article>
                </section>
            </div>
        </template>
    </div>
</template>

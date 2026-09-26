<script setup>
import { onMounted, ref } from 'vue';
import { useWorkPackagesStore } from '../stores/workPackages.js';

// A sprint's work packages on the sprint page: status, assignee and the story each
// delivers. The story link is editable here (for whoever may edit the package);
// claiming and status moves stay with the agents and the sprint board to come.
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

const STATUS_LABELS = { open: 'open', in_progress: 'in progress', done: 'done' };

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
        <h2 class="sprint-detail__stories-title">Work packages</h2>
        <p v-if="bucket.loading" class="sprint-detail__stories-empty">Loading work packages…</p>
        <p v-else-if="bucket.error" class="field__error">Could not load work packages.</p>
        <p v-else-if="bucket.items.length === 0" class="sprint-detail__stories-empty">No work packages yet.</p>
        <template v-else>
            <p v-if="error" class="field__error">{{ error }}</p>
            <ul class="sprint-detail__story-list">
                <li v-for="wp in bucket.items" :key="wp.id" class="sprint-detail__story-row work-package">
                    <span class="work-package__text">{{ wp.text }}</span>
                    <span class="badge">{{ STATUS_LABELS[wp.status] ?? wp.status }}</span>
                    <span class="sprint-detail__story-status">{{ wp.assignee?.name ?? 'unassigned' }}</span>
                    <select
                        v-if="wp.can?.update"
                        class="field__select"
                        name="story"
                        :value="wp.story?.slug ?? ''"
                        :aria-label="`Story for ${wp.text}`"
                        @change="changeStory(wp, $event)"
                    >
                        <option value="">No story</option>
                        <option v-for="s in stories" :key="s.slug" :value="s.slug">{{ s.title }}</option>
                    </select>
                    <span v-else class="sprint-detail__story-status">{{ wp.story?.title ?? 'no story' }}</span>
                </li>
            </ul>
        </template>
    </div>
</template>

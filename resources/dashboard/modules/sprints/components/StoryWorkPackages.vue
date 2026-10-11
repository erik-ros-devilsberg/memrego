<script setup>
import { computed, onMounted, ref } from 'vue';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import IconButton from '../../../shared/components/IconButton.vue';
import WorkPackageRow from './WorkPackageRow.vue';

// A story's work packages in its sprint, on the story page: the same rows as
// the sprint page (edit, claim, status, delete as each one's `can` allows),
// and adding one links it to this story. A work package belongs to a sprint
// and, optionally, to one of its stories.
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
    storySlug: { type: String, required: true },
});

const store = useWorkPackagesStore();
const bucket = store.for(props.slug, props.sprintSlug);
onMounted(() => store.load(props.slug, props.sprintSlug));

const own = computed(() => bucket.items.filter((w) => w.story?.slug === props.storySlug));

const adding = ref(false);
const draft = ref('');
const error = ref(null);

function startAdd() {
    draft.value = '';
    error.value = null;
    adding.value = true;
}

async function add() {
    error.value = null;
    try {
        await store.create(props.slug, props.sprintSlug, { text: draft.value.trim(), story: props.storySlug });
        adding.value = false;
    } catch {
        error.value = 'Could not add the work package. Please try again.';
    }
}
</script>

<template>
    <section class="card" aria-label="Work packages">
        <div class="title-row">
            <h3 class="section-title">Work packages</h3>
            <IconButton v-if="bucket.canCreate && !adding" icon="add" label="Add a work package" @click="startAdd" />
        </div>
        <p v-if="bucket.loading" class="row__meta">Loading work packages…</p>
        <p v-else-if="bucket.error" class="field__error">Could not load work packages.</p>
        <ul v-else-if="own.length" class="rows rows--plain">
            <WorkPackageRow
                v-for="wp in own"
                :key="wp.id"
                :slug="slug"
                :sprint-slug="sprintSlug"
                :work-package="wp"
                :stories="[]"
            />
        </ul>
        <p v-else class="row__meta">No work packages yet.</p>
        <form v-if="adding" class="inline-form" @submit.prevent="add">
            <input
                v-model="draft"
                class="field__input field__input--compact"
                name="new-work-package"
                placeholder="What needs doing"
                aria-label="New work package"
                required
            />
            <div class="segmented">
                <button type="button" class="btn" @click="adding = false">Cancel</button>
                <button type="submit" class="btn btn--primary" :disabled="!draft.trim()">Add</button>
            </div>
            <p v-if="error" class="field__error" role="alert">{{ error }}</p>
        </form>
    </section>
</template>

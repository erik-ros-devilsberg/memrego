<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import StoryList from '../components/StoryList.vue';
import { DEFAULT_STORY_STATUS } from '../storyStatus.js';

// The Stories menu page: one centred list whose open story folds out in place.
// The filters and the open story live in the URL query (status left out when
// it is the default, Active), so the view can be reloaded and shared.
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const router = useRouter();

const text = (value) => (typeof value === 'string' ? value : '');

const selected = computed(() => text(route.query.story) || null);

const filters = computed(() => ({
    status: text(route.query.status) || DEFAULT_STORY_STATUS,
    q: text(route.query.q),
    page: Math.max(1, Number.parseInt(text(route.query.page), 10) || 1),
}));

function writeQuery(next) {
    const query = Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '' && value != null));
    if (query.status === DEFAULT_STORY_STATUS) {
        delete query.status;
    }
    router.replace({ query });
}

// A filter change starts again on page 1 and keeps the open story.
function setFilters({ status, q }) {
    writeQuery({ status, q, story: route.query.story });
}

// Open a story, or fold the open one closed (null).
function select(storySlug) {
    writeQuery({ ...route.query, story: storySlug ?? '' });
}

function setPage(page) {
    writeQuery({ ...route.query, page: page > 1 ? String(page) : '' });
}

function created(story) {
    router.push(`/projects/${props.slug}/stories/${story.slug}`);
}
</script>

<template>
    <div data-section="stories" class="list-page">
        <section class="card">
            <StoryList
                :slug="slug"
                :filters="filters"
                :selected="selected"
                @update:filters="setFilters"
                @update:page="setPage"
                @select="select"
                @created="created"
            />
        </section>
    </div>
</template>

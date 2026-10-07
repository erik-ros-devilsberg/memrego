<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import StoryList from '../components/StoryList.vue';
import { DEFAULT_STORY_STATUS } from '../storyStatus.js';

// The Stories menu page: the list on its own, half the page wide. The filters
// live in the URL query (status left out when it is the default, Active), so a
// filtered page can be reloaded and shared. A row opens the story page.
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const router = useRouter();

const text = (value) => (typeof value === 'string' ? value : '');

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

// A filter change starts again on page 1.
function setFilters({ status, q }) {
    writeQuery({ status, q });
}

function setPage(page) {
    writeQuery({ ...route.query, page: page > 1 ? String(page) : '' });
}

function created(story) {
    router.push(`/projects/${props.slug}/stories/${story.slug}`);
}
</script>

<template>
    <div data-section="stories" class="columns columns--half">
        <section class="card">
            <StoryList
                :slug="slug"
                :filters="filters"
                @update:filters="setFilters"
                @update:page="setPage"
                @created="created"
            />
        </section>
    </div>
</template>

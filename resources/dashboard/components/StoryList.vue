<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiGet, apiPatch, ApiError } from '../api.js';
import { transitionOptions, STATUS_LABELS } from '../storyStatus.js';
import StoryForm from './StoryForm.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

const stories = ref([]);
const canCreate = ref(false);
const loading = ref(true);
const loadError = ref(false);
const includeArchived = ref(false);
const rowErrors = ref({}); // story slug -> inline error message
const showForm = ref(false);

// Statuses hidden from the default view; the toggle reveals them.
const HIDDEN_BY_DEFAULT = ['done', 'archived'];

async function load() {
    loading.value = true;
    loadError.value = false;
    try {
        const payload = await apiGet(`/api/projects/${props.slug}/stories`);
        stories.value = Array.isArray(payload.data) ? payload.data : [];
        canCreate.value = payload.meta?.can_create ?? false;
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

const visibleStories = computed(() =>
    includeArchived.value
        ? stories.value
        : stories.value.filter((s) => !HIDDEN_BY_DEFAULT.includes(s.status)),
);

function statusLabel(status) {
    return STATUS_LABELS[status] ?? status;
}

function optionsFor(story) {
    return transitionOptions(story.status);
}

async function changeStatus(story, event) {
    const target = event.target.value;
    if (target === story.status) {
        return;
    }
    rowErrors.value = { ...rowErrors.value, [story.slug]: null };
    try {
        const payload = await apiPatch(
            `/api/projects/${props.slug}/stories/${story.slug}`,
            { status: target },
        );
        // Swap in the server's authoritative copy (carries the fresh `can` block).
        stories.value = stories.value.map((s) => (s.slug === story.slug ? payload.data : s));
    } catch (e) {
        const message = e instanceof ApiError && e.body?.errors?.status?.[0]
            ? e.body.errors.status[0]
            : 'Could not update the status.';
        rowErrors.value = { ...rowErrors.value, [story.slug]: message };
        event.target.value = story.status; // revert the select
    }
}

function onCreated(story) {
    stories.value = [...stories.value, story];
    showForm.value = false;
}
</script>

<template>
    <div class="story-list">
        <div class="story-list__header">
            <label class="story-list__toggle">
                <input type="checkbox" v-model="includeArchived" />
                Show done &amp; archived
            </label>
            <button
                v-if="canCreate"
                type="button"
                class="story-list__new btn btn--primary"
                @click="showForm = true"
            >New story</button>
        </div>

        <p v-if="loading" class="story-list__status">Loading stories…</p>
        <p v-else-if="loadError" class="story-list__status story-list__status--error">
            Could not load stories.
        </p>
        <p v-else-if="visibleStories.length === 0" class="story-list__empty">
            No user stories yet.
        </p>

        <ul v-else class="story-list__rows">
            <li v-for="story in visibleStories" :key="story.slug" class="story-row">
                <div class="story-row__main">
                    <router-link
                        class="story-row__title"
                        :to="`/projects/${slug}/stories/${story.slug}`"
                    >{{ story.title }}</router-link>
                    <span class="story-row__slug">{{ story.slug }}</span>
                </div>

                <div class="story-row__status-cell">
                    <select
                        v-if="story.can?.update"
                        class="story-row__status-select"
                        :value="story.status"
                        @change="changeStatus(story, $event)"
                    >
                        <option v-for="s in optionsFor(story)" :key="s" :value="s">
                            {{ statusLabel(s) }}
                        </option>
                    </select>
                    <span v-else class="story-row__status">{{ statusLabel(story.status) }}</span>
                </div>

                <p v-if="rowErrors[story.slug]" class="story-row__error">
                    {{ rowErrors[story.slug] }}
                </p>
            </li>
        </ul>

        <StoryForm
            v-if="showForm"
            :slug="slug"
            @created="onCreated"
            @close="showForm = false"
        />
    </div>
</template>

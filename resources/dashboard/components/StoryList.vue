<script setup>
import { computed, onMounted, ref } from 'vue';
import { ApiError } from '../api.js';
import { useStoriesStore } from '../stores/stories.js';
import { transitionOptions, STATUS_LABELS } from '../storyStatus.js';
import StoryForm from './StoryForm.vue';
import VoteControl from './VoteControl.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

// This project's stories come from the shared store; the slug is fixed for the
// component's life, so one reactive bucket drives the list.
const storiesStore = useStoriesStore();
const bucket = storiesStore.for(props.slug);

const includeArchived = ref(false);
const rowErrors = ref({}); // story slug -> inline error message
const showForm = ref(false);

// Statuses hidden from the default view; the toggle reveals them.
const HIDDEN_BY_DEFAULT = ['done', 'archived'];

onMounted(() => storiesStore.load(props.slug));

const visibleStories = computed(() =>
    includeArchived.value
        ? bucket.items
        : bucket.items.filter((s) => !HIDDEN_BY_DEFAULT.includes(s.status)),
);

function statusLabel(status) {
    return STATUS_LABELS[status] ?? status;
}

function commentLabel(count = 0) {
    return count === 1 ? '1 comment' : `${count} comments`;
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
        // The store PATCHes and swaps in the server's authoritative copy.
        await storiesStore.update(props.slug, story.slug, { status: target });
    } catch (e) {
        const message = e instanceof ApiError && e.body?.errors?.status?.[0]
            ? e.body.errors.status[0]
            : 'Could not update the status.';
        rowErrors.value = { ...rowErrors.value, [story.slug]: message };
        event.target.value = story.status; // revert the select
    }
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
                v-if="bucket.canCreate"
                type="button"
                class="btn btn--primary"
                @click="showForm = true"
            >New story</button>
        </div>

        <p v-if="bucket.loading" class="story-list__status">Loading stories…</p>
        <p v-else-if="bucket.error" class="story-list__status story-list__status--error">
            Could not load stories.
        </p>
        <p v-else-if="visibleStories.length === 0" class="story-list__empty">
            No user stories yet.
        </p>

        <ul v-else class="rows">
            <li v-for="story in visibleStories" :key="story.slug" class="row row--grid">
                <div class="row__main">
                    <router-link
                        class="row__title"
                        :to="`/projects/${slug}/stories/${story.slug}`"
                    >{{ story.title }}</router-link>
                    <span class="row__slug">{{ story.slug }}</span>
                </div>

                <div class="story-row__trailing">
                    <VoteControl :slug="slug" :story="story" />
                    <span class="row__meta">{{ commentLabel(story.comment_count) }}</span>

                    <div class="story-status-cell">
                        <select
                            v-if="story.can?.update"
                            class="field__select field__select--compact"
                            :value="story.status"
                            @change="changeStatus(story, $event)"
                        >
                            <option v-for="s in optionsFor(story)" :key="s" :value="s">
                                {{ statusLabel(s) }}
                            </option>
                        </select>
                        <span v-else class="row__status">{{ statusLabel(story.status) }}</span>
                    </div>
                </div>

                <p v-if="rowErrors[story.slug]" class="row__error">
                    {{ rowErrors[story.slug] }}
                </p>
            </li>
        </ul>

        <!-- The form creates through the store, so the list updates reactively;
             it only needs to close when the form is done. -->
        <StoryForm
            v-if="showForm"
            :slug="slug"
            @close="showForm = false"
        />
    </div>
</template>

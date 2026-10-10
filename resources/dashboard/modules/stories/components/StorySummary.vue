<script setup>
import { ref } from 'vue';
import StoryEditDialog from './StoryEditDialog.vue';

// The open story, folded out under its row in the stories list (which carries
// the title, pill and counts): the description and the most common actions,
// Open story (the full page) and Edit.
defineProps({
    slug: { type: String, required: true },
    story: { type: Object, required: true },
});

const editing = ref(false);
</script>

<template>
    <section class="story-summary" aria-label="Open story">
        <p v-if="story.description" class="prose">{{ story.description }}</p>
        <p v-else class="row__meta">No description yet.</p>

        <div class="action-group">
            <div class="segmented">
                <router-link class="btn btn--primary" :to="`/projects/${slug}/stories/${story.slug}`">Open story</router-link>
                <button v-if="story.can?.update" type="button" class="btn" @click="editing = true">Edit</button>
            </div>
        </div>

        <!-- The dialog writes through the stories store, which updates the list. -->
        <StoryEditDialog v-if="editing" :slug="slug" :story="story" @saved="editing = false" @close="editing = false" />
    </section>
</template>

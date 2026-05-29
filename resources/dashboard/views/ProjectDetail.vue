<script setup>
// Placeholder for story 08. The route exists so the overview "View" links
// resolve; the real per-project workspace (metadata + section slots) lands
// in the project-detail-page sprint.
defineProps({
    slug: { type: String, required: true },
});
</script>

<template>
    <section class="project-detail">
        <router-link class="project-detail__back" to="/">← Back to projects</router-link>
        <h1 class="project-detail__heading">{{ slug }}</h1>
        <p>The per-project workspace lands in a later sprint.</p>
    </section>
</template>

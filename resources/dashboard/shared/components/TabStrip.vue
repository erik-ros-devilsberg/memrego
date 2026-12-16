<script setup>
// A row of tabs; the chosen one's key is the caller's (v-model). A tab is
// `{ key, label, count? }`: a count, when given, is a pill beside the label.
defineProps({
    tabs: { type: Array, required: true },
    // What the tabs are for, for a screen reader.
    label: { type: String, required: true },
});

const chosen = defineModel({ type: String, required: true });
</script>

<template>
    <nav class="tabs" role="tablist" :aria-label="label">
        <button
            v-for="tab in tabs"
            :key="tab.key"
            type="button"
            role="tab"
            :class="['tabs__tab', { 'tabs__tab--active': chosen === tab.key }]"
            :data-tab="tab.key"
            :aria-selected="chosen === tab.key ? 'true' : 'false'"
            @click="chosen = tab.key"
        >{{ tab.label }}<span v-if="tab.count !== undefined" class="badge badge--count">{{ tab.count }}</span></button>
    </nav>
</template>

<script setup>
import AppIcon from './AppIcon.vue';

// A square button that shows only an icon. The label is required and becomes
// both the accessible name (aria-label) and the hover tooltip (title), so an
// icon button can never ship unlabelled. Clicks and other attributes
// (disabled, classes) fall through to the <button>.
defineProps({
    icon: { type: String, required: true },
    label: { type: String, required: true },
});
</script>

<template>
    <button type="button" class="btn btn--icon" :aria-label="label" :title="label">
        <AppIcon :name="icon" />
    </button>
</template>

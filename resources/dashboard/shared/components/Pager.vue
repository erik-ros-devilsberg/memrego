<script setup>
import IconButton from './IconButton.vue';

// The line under a list: which rows are on show, and Previous / Next only where
// there is somewhere to go. `paging` is what `pageOf` (shared/paging.js) gives.
// The default slot replaces the "11–20 of 23".
defineProps({
    paging: { type: Object, required: true },
});

const emit = defineEmits(['turn']);
</script>

<template>
    <div class="list-foot">
        <span class="row__meta"><slot>{{ paging.range }}</slot></span>
        <div class="page-bar">
            <IconButton v-if="paging.page > 1" icon="previous" label="Previous page" data-action="previous-page" @click="emit('turn', paging.page - 1)" />
            <IconButton v-if="paging.page < paging.lastPage" icon="next" label="Next page" data-action="next-page" @click="emit('turn', paging.page + 1)" />
        </div>
    </div>
</template>

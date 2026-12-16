<script setup>
import { computed, reactive } from 'vue';
import AcceptanceChecklist from './AcceptanceChecklist.vue';
import PopUp from '../../../shared/components/PopUp.vue';

// The product owner's acceptance of a finished story, checked against its own
// acceptance criteria and then the project's Definition of Done
// (AcceptanceChecklist): Accept is enabled once every item is ticked, and
// confirms with the ticks. With neither list it is a plain confirmation.
const props = defineProps({
    story: { type: Object, required: true },
    items: { type: Array, default: () => [] },
    busy: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const emit = defineEmits(['confirm', 'cancel']);

const criteria = computed(() => props.story.acceptance_criteria ?? []);
const checking = computed(() => criteria.value.length > 0 || props.items.length > 0);

const state = reactive({ complete: !checking.value, ticks: { criteria: [], definition_of_done: [] } });
</script>

<template>
    <PopUp :title="`Accept ${story.title}`" @close="emit('cancel')">
        <p class="modal__message">
            <template v-if="checking">Check the story against its acceptance criteria and the Definition of Done.</template>
            <template v-else>Accept {{ story.title }} as done?</template>
        </p>
        <div class="stack">
            <AcceptanceChecklist v-if="checking" v-model:complete="state.complete" v-model:ticks="state.ticks" :criteria="criteria" :items="items" />
            <p v-if="error" class="field__error" role="alert">{{ error }}</p>
            <div class="form__actions">
                <button type="button" class="btn" data-action="not-yet" @click="emit('cancel')">Not yet</button>
                <button
                    type="button"
                    class="btn btn--primary"
                    :disabled="!state.complete || busy"
                    data-action="accept"
                    @click="emit('confirm', state.ticks)"
                >Accept</button>
            </div>
        </div>
    </PopUp>
</template>

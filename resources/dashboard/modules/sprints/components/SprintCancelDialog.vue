<script setup>
import { computed, reactive } from 'vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';

// Cancelling a sprint empties it: for each story the user chooses whether it
// goes back to the backlog or is archived. Nothing is chosen for them; the
// sprint is cancelled once every story has a choice. Emits `confirm` with the
// choices by story slug, or `cancel` to keep the sprint.
const props = defineProps({
    // The sprint's stories, the stories store's rows.
    stories: { type: Array, default: () => [] },
});

const emit = defineEmits(['confirm', 'cancel']);

const state = reactive({ choices: {} });

const complete = computed(() => props.stories.every((s) => state.choices[s.slug]));
const chosen = () => Object.fromEntries(props.stories.map((s) => [s.slug, state.choices[s.slug]]));
</script>

<template>
    <ConfirmDialog
        title="Cancel sprint"
        :message="stories.length ? 'Each story leaves the sprint. Choose where it goes.' : 'The sprint has no stories.'"
        confirm-label="Yes, cancel it"
        cancel-label="Keep sprint"
        :confirm-disabled="!complete"
        @confirm="emit('confirm', chosen())"
        @cancel="emit('cancel')"
    >
        <ul v-if="stories.length" class="rows rows--plain">
            <li v-for="s in stories" :key="s.slug" class="row">
                <span class="row__title">{{ s.title }}</span>
                <fieldset class="field__choices row__end">
                    <label class="field__choice">
                        <input v-model="state.choices[s.slug]" type="radio" :name="`cancel-${s.slug}`" value="backlog" />
                        Back to the backlog
                    </label>
                    <label class="field__choice">
                        <input v-model="state.choices[s.slug]" type="radio" :name="`cancel-${s.slug}`" value="archive" />
                        Archive
                    </label>
                </fieldset>
            </li>
        </ul>
    </ConfirmDialog>
</template>

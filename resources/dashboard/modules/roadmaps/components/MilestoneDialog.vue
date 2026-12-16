<script setup>
import { computed, reactive } from 'vue';
import { refusedFields } from '../../../shared/refusal.js';
import { dayDate, shortDate } from '../../../shared/dates.js';
import { useRoadmapsStore } from '../stores/roadmaps.js';
import CommentThread from '../../comments/components/CommentThread.vue';
import PopUp from '../../../shared/components/PopUp.vue';
import TabStrip from '../../../shared/components/TabStrip.vue';
import { detailsAndComments } from '../../../shared/tabs.js';

// One milestone of a roadmap, opened from its title (or "Add milestone", with
// no `milestone`). Details: its title, description, target date and (a saved
// one only) whether it is reached, edited with Save by whoever may update the
// roadmap, else read. Comments (a saved one
// only): its thread, for every viewer.
const props = defineProps({
    slug: { type: String, required: true },
    roadmap: { type: Object, required: true },
    milestone: { type: Object, default: null },
});

const emit = defineEmits(['close']);

const store = useRoadmapsStore();
const isNew = computed(() => props.milestone === null);
const canUpdate = computed(() => props.roadmap.can?.update === true);

// The tab shown, and the draft, copied once when the dialog opens.
const state = reactive({
    tab: 'details',
    form: {
        title: props.milestone?.title ?? '',
        description: props.milestone?.description ?? '',
        target_date: props.milestone?.target_date ?? '',
        reached: props.milestone?.reached === true,
    },
    busy: false,
    errors: {},
    error: null,
});

async function save() {
    state.busy = true;
    state.errors = {};
    state.error = null;
    const body = {
        title: state.form.title.trim(),
        description: state.form.description.trim() || null,
        target_date: state.form.target_date || null,
        ...(isNew.value ? {} : { reached: state.form.reached }),
    };
    try {
        if (isNew.value) await store.addMilestone(props.roadmap.id, body);
        else await store.updateMilestone(props.milestone.id, body);
        emit('close');
    } catch (e) {
        state.errors = refusedFields(e) ?? {};
        state.error = refusedFields(e) ? null : 'Could not save the milestone. Please try again.';
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <PopUp :title="isNew ? 'New milestone' : 'Milestone'" @close="emit('close')">
        <p class="row__meta">{{ roadmap.name }}</p>

        <TabStrip v-if="!isNew" v-model="state.tab" :tabs="detailsAndComments(milestone)" label="Details or comments" />

        <CommentThread v-if="state.tab === 'comments'" :slug="slug" type="milestone" :owner="milestone.id" :version="milestone.updated_at" />

        <form v-else-if="canUpdate" class="form" @submit.prevent="save">
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <label class="field">
                <span class="field__label">Title</span>
                <input v-model="state.form.title" class="field__input" name="title" maxlength="255" required />
                <span v-if="state.errors.title" class="field__error">{{ state.errors.title[0] }}</span>
            </label>
            <label class="field">
                <span class="field__label">Description</span>
                <textarea v-model="state.form.description" class="field__input" name="description" rows="4"></textarea>
                <span v-if="state.errors.description" class="field__error">{{ state.errors.description[0] }}</span>
            </label>
            <label class="field">
                <span class="field__label">Target date (optional)</span>
                <input v-model="state.form.target_date" type="date" class="field__input" name="target_date" />
                <span v-if="state.errors.target_date" class="field__error">{{ state.errors.target_date[0] }}</span>
            </label>
            <div v-if="!isNew" class="field">
                <span class="field__label">Reached</span>
                <label class="field__choice">
                    <input v-model="state.form.reached" type="checkbox" name="reached" />
                    This milestone is reached{{ milestone.reached ? ` (${shortDate(milestone.reached_at)})` : '' }}
                </label>
            </div>
            <div class="form__actions">
                <button type="button" class="btn" data-action="cancel" @click="emit('close')">Cancel</button>
                <button type="submit" class="btn btn--primary" :disabled="state.busy || !state.form.title.trim()" data-action="save">Save</button>
            </div>
        </form>
        <div v-else class="stack">
            <p class="card__title">{{ milestone.title }}</p>
            <p v-if="milestone.target_date" class="row__meta">Target: {{ dayDate(milestone.target_date) }}</p>
            <p v-if="milestone.reached" class="row__meta">Reached {{ shortDate(milestone.reached_at) }}</p>
            <p v-if="milestone.description" class="prose">{{ milestone.description }}</p>
        </div>
    </PopUp>
</template>

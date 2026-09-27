<script setup>
import { computed, onBeforeUnmount, onMounted, reactive } from 'vue';

// Closing a sprint: every unfinished item is listed with an explicit choice and
// none is preselected, so nothing is junked by accident. Close stays disabled
// until every item has a choice; the parent sends them in one request.
const props = defineProps({
    sprint: { type: Object, required: true },
    workPackages: { type: Array, default: () => [] },
    // Other open sprints of the project an item can move into.
    openSprints: { type: Array, default: () => [] },
    busy: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const emit = defineEmits(['confirm', 'cancel']);

const stories = computed(() => (props.sprint.stories ?? []).filter((s) => s.status !== 'done'));
// Keep each criterion's index: the API addresses criteria by position.
const criteria = computed(() => (props.sprint.acceptance_criteria ?? [])
    .map((c, index) => ({ ...c, index }))
    .filter((c) => !c.done && !c.waived));
const workPackages = computed(() => props.workPackages.filter((w) => w.status !== 'done'));

// Every item starts on the empty "Choose…" option.
const choices = reactive({
    stories: Object.fromEntries(stories.value.map((s) => [s.slug, ''])),
    criteria: Object.fromEntries(criteria.value.map((c) => [c.index, ''])),
    workPackages: Object.fromEntries(workPackages.value.map((w) => [w.id, ''])),
});

const total = computed(() => stories.value.length + criteria.value.length + workPackages.value.length);
const decided = computed(() => stories.value.filter((s) => choices.stories[s.slug]).length
    + criteria.value.filter((c) => choices.criteria[c.index]).length
    + workPackages.value.filter((w) => choices.workPackages[w.id]).length);
const complete = computed(() => decided.value === total.value);

const confirmLabel = computed(() => (total.value === 0 ? 'Close sprint' : `Close sprint (${decided.value} decided)`));

function confirm() {
    if (!complete.value) {
        return;
    }
    emit('confirm', {
        unfinished: Object.fromEntries(stories.value.map((s) => [s.slug, choices.stories[s.slug]])),
        criteria: Object.fromEntries(criteria.value.map((c) => [c.index, choices.criteria[c.index]])),
        work_packages: Object.fromEntries(workPackages.value.map((w) => [w.id, choices.workPackages[w.id]])),
    });
}

function onKey(e) {
    if (e.key === 'Escape') {
        emit('cancel');
    }
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <div class="modal-overlay" @click.self="emit('cancel')">
        <div class="modal close-sprint" role="dialog" aria-modal="true" aria-label="Close sprint">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('cancel')">&times;</button>
            <h3 class="modal__heading">Close {{ sprint.name }}</h3>

            <p v-if="total === 0" class="modal__message">Everything is finished. Close this sprint?</p>
            <p v-else class="modal__message">
                Decide what happens to each unfinished item. Nothing is chosen for you.
            </p>

            <section v-if="stories.length" class="close-sprint__group">
                <h4 class="close-sprint__title">Stories not accepted</h4>
                <label v-for="s in stories" :key="s.slug" class="close-sprint__item">
                    <span class="close-sprint__text">{{ s.title }}</span>
                    <select v-model="choices.stories[s.slug]" class="field__select" :name="`story-${s.slug}`">
                        <option value="" disabled>Choose…</option>
                        <option value="accept" :disabled="s.status !== 'in_sprint'">Accept as done</option>
                        <option value="backlog">Back to the backlog</option>
                        <option v-for="o in openSprints" :key="o.slug" :value="o.slug">Move to {{ o.name }}</option>
                    </select>
                </label>
            </section>

            <section v-if="criteria.length" class="close-sprint__group">
                <h4 class="close-sprint__title">Criteria not met</h4>
                <label v-for="c in criteria" :key="c.index" class="close-sprint__item">
                    <span class="close-sprint__text">{{ c.text }}</span>
                    <select v-model="choices.criteria[c.index]" class="field__select" :name="`criterion-${c.index}`">
                        <option value="" disabled>Choose…</option>
                        <option value="met">Mark as met</option>
                        <option value="waived">Waive</option>
                        <option v-for="o in openSprints" :key="o.slug" :value="o.slug">Carry to {{ o.name }}</option>
                    </select>
                </label>
            </section>

            <section v-if="workPackages.length" class="close-sprint__group">
                <h4 class="close-sprint__title">Work packages not done</h4>
                <label v-for="w in workPackages" :key="w.id" class="close-sprint__item">
                    <span class="close-sprint__text">
                        {{ w.text }}
                        <small v-if="w.story" class="close-sprint__hint">{{ w.story.title }}</small>
                    </span>
                    <select v-model="choices.workPackages[w.id]" class="field__select" :name="`work-package-${w.id}`">
                        <option value="" disabled>Choose…</option>
                        <option value="done">Mark as done</option>
                        <option value="drop">Drop it</option>
                        <option v-for="o in openSprints" :key="o.slug" :value="o.slug">Move to {{ o.name }}</option>
                    </select>
                </label>
            </section>

            <p v-if="error" class="field__error">{{ error }}</p>

            <div class="form__actions">
                <button type="button" class="btn" @click="emit('cancel')">Keep open</button>
                <button
                    type="button"
                    class="btn btn--primary"
                    :disabled="!complete || busy"
                    @click="confirm"
                >{{ confirmLabel }}</button>
            </div>
        </div>
    </div>
</template>

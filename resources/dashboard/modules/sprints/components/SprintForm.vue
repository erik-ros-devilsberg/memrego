<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { slugify } from '../../../shared/text.js';

// Plan a new sprint from the Sprints page: name, goal, dates, and optionally
// stories from the backlog. It is proposed; the product owner approves it,
// which starts it. The created sprint is emitted so the page opens it.
const props = defineProps({
    slug: { type: String, required: true },
});

const emit = defineEmits(['created', 'close']);

const sprintsStore = useSprintsStore();
const storiesStore = useStoriesStore();
const stories = storiesStore.for(props.slug);

onMounted(() => storiesStore.load(props.slug));

// Only stories nobody has planned yet can join a new sprint.
const offered = computed(() => stories.items.filter((s) => s.status === 'backlog' || s.status === 'shaping'));

const form = reactive({ name: '', goal: '', start_date: '', end_date: '', stories: [] });
const busy = ref(false);
const error = ref(null);

async function propose() {
    busy.value = true;
    error.value = null;
    try {
        const sprint = await sprintsStore.create(props.slug, {
            name: form.name,
            slug: slugify(form.name),
            goal: form.goal,
            start_date: form.start_date,
            end_date: form.end_date,
            stories: form.stories,
        });
        emit('created', sprint);
    } catch (e) {
        const errors = e instanceof ApiError ? e.body?.errors : null;
        error.value = errors ? Object.values(errors)[0][0] : 'Could not plan the sprint. Please try again.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Plan a new sprint">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">Plan a new sprint</h3>
            <form class="form" @submit.prevent="propose">
                <label class="field">
                    <span class="field__label">Name</span>
                    <input v-model="form.name" class="field__input" name="name" required />
                </label>
                <label class="field">
                    <span class="field__label">Goal</span>
                    <textarea v-model="form.goal" class="field__input" name="goal" rows="3"></textarea>
                </label>
                <div class="columns columns--half">
                    <label class="field">
                        <span class="field__label">Start</span>
                        <input v-model="form.start_date" class="field__input" type="date" name="start_date" />
                    </label>
                    <label class="field">
                        <span class="field__label">End</span>
                        <input v-model="form.end_date" class="field__input" type="date" name="end_date" />
                    </label>
                </div>
                <fieldset v-if="offered.length" class="checklist">
                    <legend class="field__label">Stories from the backlog</legend>
                    <label v-for="story in offered" :key="story.slug" class="checklist__item">
                        <input v-model="form.stories" type="checkbox" :value="story.slug" />
                        {{ story.title }}
                    </label>
                </fieldset>
                <p v-if="error" class="field__error" role="alert">{{ error }}</p>
                <div class="form__actions">
                    <button type="button" class="btn" @click="emit('close')">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="busy">Propose sprint</button>
                </div>
            </form>
        </div>
    </div>
</template>

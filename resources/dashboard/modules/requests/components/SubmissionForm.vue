<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useSubmissionsStore } from '../stores/submissions.js';

const props = defineProps({
    slug: { type: String, required: true },
    // When present the form edits an existing submission; otherwise it creates one.
    submission: { type: Object, default: null },
});

const emit = defineEmits(['saved', 'close']);

// Escape closes the dialog, as the close button and a click outside do.
function onKey(e) {
    if (e.key === 'Escape') emit('close');
}
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));

const submissionsStore = useSubmissionsStore();

const editing = computed(() => props.submission !== null);

const form = reactive({
    type: props.submission?.type ?? 'feature',
    title: props.submission?.title ?? '',
    body: props.submission?.body ?? '',
});

const errors = ref({}); // field -> [messages]
const formError = ref(null);
const submitting = ref(false);

async function submit() {
    submitting.value = true;
    errors.value = {};
    formError.value = null;
    try {
        // The description is optional — a title often says it all; send null when blank.
        const body = { type: form.type, title: form.title, body: form.body || null };
        // Write through the store so the list reflects the change without a reload.
        const saved = editing.value
            ? await submissionsStore.update(props.slug, props.submission.id, body)
            : await submissionsStore.create(props.slug, body);
        emit('saved', saved);
        emit('close');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            errors.value = e.body.errors;
        } else {
            formError.value = 'Could not send your request. Please try again.';
        }
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Submit a request">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">
                {{ editing ? 'Edit request' : 'New request' }}
            </h3>

            <form class="form" @submit.prevent="submit">
                <p v-if="formError" class="field__error">{{ formError }}</p>

                <!-- The story that covers this request, once it has been triaged.
                     Read-only here: linking is triage, done from the request list. -->
                <p v-if="submission?.user_story" class="row__meta">
                    Covered by
                    <router-link :to="`/projects/${slug}/stories/${submission.user_story.slug}`">
                        {{ submission.user_story.title }}
                    </router-link>
                </p>

                <label class="field">
                    <span class="field__label">Title</span>
                    <input class="field__input" name="title" v-model="form.title" required />
                    <span v-if="errors.title" class="field__error">{{ errors.title[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Details (optional)</span>
                    <textarea class="field__input" name="body" v-model="form.body" rows="6"></textarea>
                    <span v-if="errors.body" class="field__error">{{ errors.body[0] }}</span>
                </label>

                <!-- The feature / bug choice sits bottom left, beside the buttons. -->
                <div class="form__actions form__actions--split">
                    <fieldset class="field__choices">
                        <label class="field__choice">
                            <input type="radio" name="type" value="feature" v-model="form.type" />
                            Feature
                        </label>
                        <label class="field__choice">
                            <input type="radio" name="type" value="bug" v-model="form.type" />
                            Bug
                        </label>
                    </fieldset>
                    <div class="form__actions__right">
                        <button type="button" class="btn" @click="emit('close')">Cancel</button>
                        <button type="submit" class="btn btn--primary" :disabled="submitting">
                            Save
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { ApiError } from '../../../shared/api.js';
import AppIcon from '../../../shared/components/AppIcon.vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import { useSubmissionsStore } from '../stores/submissions.js';

// Images are picked, dropped on the form or pasted into it, and go up once the
// request is saved (a new request has nowhere to hold them before). A saved
// image is removed at once, after confirming.
const MAX_IMAGE_BYTES = 3 * 1024 * 1024;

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
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    pending.value.forEach((p) => URL.revokeObjectURL?.(p.preview));
});

const submissionsStore = useSubmissionsStore();

// The request being edited; a new one once it is created, so saving again
// (after a failed upload) edits it rather than filing it twice.
const current = ref(props.submission);
const editing = computed(() => current.value !== null);

const savedImages = ref([...(props.submission?.images ?? [])]);
const pending = ref([]); // { key, file, preview }
const imageErrors = ref([]);
const dragging = ref(false);
const removing = ref(null);
let nextKey = 0;

function addFiles(files) {
    imageErrors.value = [];
    for (const file of files) {
        if (!file.type?.startsWith('image/')) {
            imageErrors.value.push(`${file.name} is not an image.`);
        } else if (file.size > MAX_IMAGE_BYTES) {
            imageErrors.value.push(`${file.name} is larger than 3 MB.`);
        } else {
            pending.value.push({ key: nextKey++, file, preview: URL.createObjectURL?.(file) ?? '' });
        }
    }
}

function onPick(event) {
    addFiles([...(event.target.files ?? [])]);
    event.target.value = '';
}

// Only a paste that carries files is taken; text pastes as usual.
function onPaste(event) {
    const files = [...(event.clipboardData?.files ?? [])];
    if (files.length) {
        event.preventDefault();
        addFiles(files);
    }
}

function onDrop(event) {
    dragging.value = false;
    addFiles([...(event.dataTransfer?.files ?? [])]);
}

function unpick(item) {
    URL.revokeObjectURL?.(item.preview);
    pending.value = pending.value.filter((p) => p !== item);
}

async function removeSaved() {
    const image = removing.value;
    removing.value = null;
    try {
        await submissionsStore.removeImage(props.slug, current.value.id, image.id);
        savedImages.value = savedImages.value.filter((i) => i.id !== image.id);
    } catch {
        imageErrors.value = ['Could not remove the image. Please try again.'];
    }
}

// Upload what is pending, one by one; stop at the first refusal and say why.
async function uploadPending() {
    while (pending.value.length) {
        const item = pending.value[0];
        try {
            current.value = await submissionsStore.addImage(props.slug, current.value.id, item.file);
        } catch (e) {
            const reason = e instanceof ApiError ? e.body?.errors?.image?.[0] : null;
            imageErrors.value = [`${item.file.name}: ${reason ?? 'could not be uploaded.'}`];
            return false;
        }
        savedImages.value = current.value.images ?? savedImages.value;
        unpick(item);
    }
    return true;
}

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
        current.value = editing.value
            ? await submissionsStore.update(props.slug, current.value.id, body)
            : await submissionsStore.create(props.slug, body);
        if (!(await uploadPending())) return;
        emit('saved', current.value);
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
        <div class="modal" :class="{ 'modal--drop': dragging }" role="dialog" aria-modal="true" aria-label="Submit a request">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">
                {{ editing ? 'Edit request' : 'New request' }}
            </h3>

            <form
                class="form"
                @submit.prevent="submit"
                @paste="onPaste"
                @dragover.prevent="dragging = true"
                @dragleave="dragging = false"
                @drop.prevent="onDrop"
            >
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

                <div class="field">
                    <span class="field__label">Images (optional)</span>
                    <div v-if="savedImages.length || pending.length" class="thumbs">
                        <div v-for="(image, i) in savedImages" :key="`saved-${image.id}`" class="thumbs__item" data-image>
                            <img :src="image.url" :alt="`Image ${i + 1}`" />
                            <button type="button" class="thumbs__remove" :aria-label="`Remove image ${i + 1}`" :title="`Remove image ${i + 1}`" @click="removing = image">
                                <AppIcon name="remove" />
                            </button>
                        </div>
                        <div v-for="item in pending" :key="`new-${item.key}`" class="thumbs__item" data-image>
                            <img :src="item.preview" :alt="item.file.name" />
                            <button type="button" class="thumbs__remove" :aria-label="`Remove ${item.file.name}`" :title="`Remove ${item.file.name}`" @click="unpick(item)">
                                <AppIcon name="remove" />
                            </button>
                        </div>
                    </div>
                    <label class="btn">
                        Add images
                        <input class="visually-hidden" type="file" accept="image/*" multiple aria-label="Add images" @change="onPick" />
                    </label>
                    <span class="row__meta">Or drop or paste them here: JPEG, PNG, GIF or WebP, at most 3 MB each.</span>
                    <span v-for="message in imageErrors" :key="message" class="field__error" role="alert">{{ message }}</span>
                </div>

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

        <ConfirmDialog
            v-if="removing"
            title="Remove image"
            message="The image is deleted for good."
            confirm-label="Remove"
            @confirm="removeSaved"
            @cancel="removing = null"
        />
    </div>
</template>

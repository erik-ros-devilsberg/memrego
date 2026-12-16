<script setup>
import { computed, onBeforeUnmount, reactive } from 'vue';
import { refusalText, refusedFields } from '../../../shared/refusal.js';
import AppIcon from '../../../shared/components/AppIcon.vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import PopUp from '../../../shared/components/PopUp.vue';
import { useSubmissionsStore } from '../stores/submissions.js';
import { useInstallationStore } from '../../installation/stores/installation.js';

// Images are picked, dropped on the form or pasted into it, and go up once the
// request is saved (a new request has nowhere to hold them before). A saved
// image is removed at once, after confirming. The size cap is the
// installation's (`imageMaxMb`), checked before sending.

const props = defineProps({
    slug: { type: String, required: true },
    // When present the form edits an existing submission; otherwise it creates one.
    submission: { type: Object, default: null },
});

const emit = defineEmits(['saved', 'close']);

onBeforeUnmount(() => state.pending.forEach((p) => URL.revokeObjectURL?.(p.preview)));

const submissionsStore = useSubmissionsStore();
const installation = useInstallationStore();

// The form's draft. `id` is the request being edited, read from the store; a
// new one once it is created, so saving again (after a failed upload) edits it
// rather than filing it twice. Its saved images are the store's, so an upload
// or removal shows here; `pending` are picked images not yet sent.
const state = reactive({
    id: props.submission?.id ?? null,
    fields: {
        type: props.submission?.type ?? 'feature',
        title: props.submission?.title ?? '',
        body: props.submission?.body ?? '',
        status: props.submission?.status ?? 'new',
        reason: props.submission?.decline_reason ?? '',
    },
    pending: [], // { key, file, preview }
    imageErrors: [],
    dragging: false,
    removing: null, // the saved image waiting for its confirmation
    errors: {}, // field -> [messages]
    formError: null,
    submitting: false,
});
let nextKey = 0;

const current = computed(() => (state.id === null ? null : submissionsStore.find(state.id)));
const editing = computed(() => state.id !== null);
// Whoever decides on requests sets the status here too. Promoted is shown when
// the request is, but never chosen: it follows the attached story.
const canTriage = computed(() => editing.value && props.submission?.can?.triage === true);
const STATUSES = [{ value: 'new', label: 'New' }, { value: 'declined', label: 'Declined' }, { value: 'done', label: 'Done' }];

// Only a status changed here is sent, so one set by someone else meanwhile stays.
const start = { status: state.fields.status, reason: state.fields.reason };
function saveStatus() {
    const { status } = state.fields;
    const reason = state.fields.reason.trim();
    if (status === start.status && (status !== 'declined' || reason === start.reason)) return null;
    if (status === 'declined') return submissionsStore.decline(state.id, reason);
    return status === 'done' ? submissionsStore.markDone(state.id) : submissionsStore.reopen(state.id);
}

const savedImages = computed(() => current.value?.images ?? []);

function addFiles(files) {
    state.imageErrors = [];
    for (const file of files) {
        if (!file.type?.startsWith('image/')) {
            state.imageErrors.push(`${file.name} is not an image.`);
        } else if (file.size > installation.imageMaxMb * 1024 * 1024) {
            state.imageErrors.push(`${file.name} is larger than ${installation.imageMaxMb} MB.`);
        } else {
            state.pending.push({ key: nextKey++, file, preview: URL.createObjectURL?.(file) ?? '' });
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
    state.dragging = false;
    addFiles([...(event.dataTransfer?.files ?? [])]);
}

function unpick(item) {
    URL.revokeObjectURL?.(item.preview);
    state.pending = state.pending.filter((p) => p !== item);
}

async function removeSaved() {
    const image = state.removing;
    state.removing = null;
    try {
        await submissionsStore.removeImage(state.id, image.id);
    } catch {
        state.imageErrors = ['Could not remove the image. Please try again.'];
    }
}

// Upload what is pending, one by one; stop at the first refusal and say why.
async function uploadPending() {
    while (state.pending.length) {
        const item = state.pending[0];
        try {
            await submissionsStore.addImage(state.id, item.file);
        } catch (e) {
            state.imageErrors = [`${item.file.name}: ${refusalText(e, 'could not be uploaded.')}`];
            return false;
        }
        unpick(item);
    }
    return true;
}

async function submit() {
    state.submitting = true;
    state.errors = {};
    state.formError = null;
    try {
        // The description is optional — a title often says it all; send null when blank.
        const { type, title, body } = state.fields;
        const sent = { type, title, body: body || null };
        const saved = editing.value
            ? await submissionsStore.update(state.id, sent)
            : await submissionsStore.create(sent);
        state.id = saved.id;
        if (canTriage.value) await saveStatus();
        if (!(await uploadPending())) return;
        emit('saved', current.value);
        emit('close');
    } catch (e) {
        state.errors = refusedFields(e) ?? {};
        state.formError = refusedFields(e) ? null : 'Could not send your request. Please try again.';
    } finally {
        state.submitting = false;
    }
}
</script>

<template>
    <PopUp :title="editing ? 'Edit request' : 'New request'" :class="{ 'modal--drop': state.dragging }" @close="emit('close')">
        <form
            class="form"
            @submit.prevent="submit"
            @paste="onPaste"
            @dragover.prevent="state.dragging = true"
            @dragleave="state.dragging = false"
            @drop.prevent="onDrop"
        >
            <p v-if="state.formError" class="field__error">{{ state.formError }}</p>

            <!-- The story that covers this request, once it has been triaged.
                 Read-only here: linking is triage, done from the request list. -->
            <p v-if="current?.user_story" class="row__meta">
                Covered by
                <router-link :to="`/projects/${slug}/stories/${current.user_story.slug}`">
                    {{ current.user_story.title }}
                </router-link>
            </p>

            <label class="field">
                <span class="field__label">Title</span>
                <input class="field__input" name="title" v-model="state.fields.title" required />
                <span v-if="state.errors.title" class="field__error">{{ state.errors.title[0] }}</span>
            </label>

            <label class="field">
                <span class="field__label">Details (optional)</span>
                <textarea class="field__input" name="body" v-model="state.fields.body" rows="6"></textarea>
                <span v-if="state.errors.body" class="field__error">{{ state.errors.body[0] }}</span>
            </label>

            <template v-if="canTriage">
                <label class="field">
                    <span class="field__label">Status</span>
                    <select v-model="state.fields.status" class="field__select" name="status">
                        <option v-if="start.status === 'promoted'" value="promoted" disabled>Promoted (follows its story)</option>
                        <option v-for="option in STATUSES" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                </label>
                <label v-if="state.fields.status === 'declined'" class="field">
                    <span class="field__label">Reason (optional, the requester sees it)</span>
                    <textarea v-model="state.fields.reason" class="field__input" name="reason" rows="3" maxlength="1000"></textarea>
                    <span v-if="state.errors.reason" class="field__error" role="alert">{{ state.errors.reason[0] }}</span>
                </label>
            </template>

            <div class="field">
                <span class="field__label">Images (optional)</span>
                <div v-if="savedImages.length || state.pending.length" class="thumbs">
                    <div v-for="(image, i) in savedImages" :key="`saved-${image.id}`" class="thumbs__item" data-image>
                        <img :src="image.url" :alt="`Image ${i + 1}`" />
                        <button type="button" class="thumbs__remove" :aria-label="`Remove image ${i + 1}`" :title="`Remove image ${i + 1}`" data-action="remove-image" @click="state.removing = image">
                            <AppIcon name="remove" />
                        </button>
                    </div>
                    <div v-for="item in state.pending" :key="`new-${item.key}`" class="thumbs__item" data-image>
                        <img :src="item.preview" :alt="item.file.name" />
                        <button type="button" class="thumbs__remove" :aria-label="`Remove ${item.file.name}`" :title="`Remove ${item.file.name}`" data-action="unpick-image" @click="unpick(item)">
                            <AppIcon name="remove" />
                        </button>
                    </div>
                </div>
                <label class="btn">
                    Add images
                    <input class="visually-hidden" type="file" accept="image/*" multiple aria-label="Add images" @change="onPick" />
                </label>
                <span class="row__meta">Or drop or paste them here: JPEG, PNG, GIF or WebP, at most {{ installation.imageMaxMb }} MB each.</span>
                <span v-for="message in state.imageErrors" :key="message" class="field__error" role="alert">{{ message }}</span>
            </div>

            <!-- The feature / bug choice sits bottom left, beside the buttons. -->
            <div class="form__actions form__actions--split">
                <fieldset class="field__choices">
                    <label class="field__choice">
                        <input type="radio" name="type" value="feature" v-model="state.fields.type" />
                        Feature
                    </label>
                    <label class="field__choice">
                        <input type="radio" name="type" value="bug" v-model="state.fields.type" />
                        Bug
                    </label>
                </fieldset>
                <div class="form__actions__right">
                    <button type="button" class="btn" data-action="cancel" @click="emit('close')">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="state.submitting" data-action="save">
                        Save
                    </button>
                </div>
            </div>
        </form>
    </PopUp>

    <ConfirmDialog
        v-if="state.removing"
        title="Remove image"
        message="The image is deleted for good."
        confirm-label="Remove"
        @confirm="removeSaved"
        @cancel="state.removing = null"
    />
</template>

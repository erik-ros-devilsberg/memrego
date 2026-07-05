<script setup>
import { onMounted, ref } from 'vue';
import { apiGet } from '../api.js';
import SubmissionForm from './SubmissionForm.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

const submissions = ref([]);
const canCreate = ref(false);
const loading = ref(true);
const loadError = ref(false);
const showForm = ref(false);
const editing = ref(null); // the submission being edited, or null for a new one

async function load() {
    loading.value = true;
    loadError.value = false;
    try {
        const payload = await apiGet(`/api/projects/${props.slug}/submissions`);
        submissions.value = Array.isArray(payload.data) ? payload.data : [];
        canCreate.value = payload.meta?.can_create ?? false;
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

function openNew() {
    editing.value = null;
    showForm.value = true;
}

function openEdit(submission) {
    editing.value = submission;
    showForm.value = true;
}

function close() {
    showForm.value = false;
    editing.value = null;
}

// Replace an edited row in place; prepend a brand-new one so it's seen first.
function onSaved(saved) {
    const index = submissions.value.findIndex((s) => s.id === saved.id);
    if (index === -1) {
        submissions.value = [saved, ...submissions.value];
    } else {
        submissions.value = submissions.value.map((s) => (s.id === saved.id ? saved : s));
    }
    close();
}
</script>

<template>
    <div class="submission-list">
        <div class="submission-list__header">
            <button
                v-if="canCreate"
                type="button"
                class="submission-list__new btn btn--primary"
                @click="openNew"
            >New request</button>
        </div>

        <p v-if="loading" class="submission-list__status">Loading requests…</p>
        <p v-else-if="loadError" class="submission-list__status submission-list__status--error">
            Could not load requests.
        </p>
        <p v-else-if="submissions.length === 0" class="submission-list__empty">
            No requests yet.
        </p>

        <ul v-else class="submission-list__rows">
            <li v-for="s in submissions" :key="s.id" class="submission-row">
                <div class="submission-row__main">
                    <span :class="['badge', `badge--${s.type}`]" class="submission-row__type">{{ s.type }}</span>
                    <span class="submission-row__title">{{ s.title }}</span>
                </div>
                <p class="submission-row__body">{{ s.body }}</p>
                <div class="submission-row__meta">
                    <span class="submission-row__status">{{ s.status }}</span>
                    <button
                        v-if="s.can?.update"
                        type="button"
                        class="submission-row__edit btn btn--outline"
                        @click="openEdit(s)"
                    >Edit</button>
                </div>
            </li>
        </ul>

        <SubmissionForm
            v-if="showForm"
            :slug="slug"
            :submission="editing"
            @saved="onSaved"
            @close="close"
        />
    </div>
</template>

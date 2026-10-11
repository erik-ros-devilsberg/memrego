<script setup>
import { onMounted, ref } from 'vue';
import { apiGet } from '../../../shared/api.js';
import { useSubmissionsStore } from '../stores/submissions.js';

// Pick an open request to link to a story (the story page, product owners
// only; the API refuses anyone else). Lists the project's new requests; the
// link goes through the submissions store, like Add to story on a request.
const props = defineProps({
    slug: { type: String, required: true },
    storyId: { type: Number, required: true },
});

const emit = defineEmits(['linked', 'close']);

const submissionsStore = useSubmissionsStore();
const requests = ref([]);
const loading = ref(true);
const error = ref(null);

onMounted(async () => {
    try {
        requests.value = (await apiGet(`/api/projects/${props.slug}/submissions?status=new`)).data ?? [];
    } catch {
        error.value = 'Could not load the open requests.';
    } finally {
        loading.value = false;
    }
});

async function link(request) {
    error.value = null;
    try {
        await submissionsStore.attachStory(props.slug, request.id, props.storyId);
        emit('linked');
    } catch {
        error.value = 'Could not link the request. Please try again.';
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Link a request">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">Link a request</h3>
            <p v-if="loading" class="row__meta">Loading requests…</p>
            <p v-else-if="!requests.length && !error" class="row__meta">No open requests.</p>
            <ul v-else class="rows modal__list">
                <li v-for="request in requests" :key="request.id">
                    <button type="button" class="row row--link" @click="link(request)">
                        <span class="row__title">{{ request.title }}</span>
                    </button>
                </li>
            </ul>
            <p v-if="error" class="field__error" role="alert">{{ error }}</p>
        </div>
    </div>
</template>

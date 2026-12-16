<script setup>
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { closesFold } from '../../../shared/fold.js';
import IconButton from '../../../shared/components/IconButton.vue';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { useRoadmapsStore } from '../stores/roadmaps.js';
import RoadmapDetail from '../components/RoadmapDetail.vue';
import RoadmapDialog from '../components/RoadmapDialog.vue';

// The Roadmaps menu page: the project's roadmaps (its scenarios for the
// future) as a fold-out list, the chosen one first and marked. The open
// roadmap is in the URL (`?roadmap=`), so a link from the event log opens it.
// Everything is read from the roadmaps store, which the project layout loads.
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const router = useRouter();
const store = useRoadmapsStore();
const live = useLiveEventsStore();

const requestedId = computed(() => Number.parseInt(typeof route.query.roadmap === 'string' ? route.query.roadmap : '', 10) || null);

// Open a roadmap, or fold the open one closed (null).
function select(id) {
    const { roadmap: _open, ...query } = route.query;
    router.replace({ query: id == null ? query : { ...query, roadmap: String(id) } });
}

// Opening a roadmap counts as interacting with it.
watch(requestedId, (id) => {
    store.open(id);
    if (id) live.seen(props.slug, `roadmap:${id}`);
}, { immediate: true });

// A deleted roadmap leaves the URL too.
watch(() => store.openId && store.loaded && !store.find(store.openId), (gone) => {
    if (gone) select(null);
});

const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

function meta(roadmap) {
    return [
        plural(roadmap.milestones.length, 'milestone'),
        roadmap.comment_count ? plural(roadmap.comment_count, 'comment') : null,
    ].filter(Boolean).join(' · ');
}

function closeOnBody(event) {
    if (closesFold(event)) select(null);
}
</script>

<template>
    <div data-section="roadmaps" class="list-page">
        <section class="card">
            <div class="page-bar">
                <h2 class="section-title">Roadmaps</h2>
                <IconButton v-if="store.canCreate" icon="add" label="New roadmap" class="page-bar__end" data-action="new-roadmap" @click="store.show('new')" />
            </div>

            <p v-if="store.loading" class="row__meta">Loading roadmaps…</p>
            <p v-else-if="store.error" class="field__error">Could not load roadmaps.</p>
            <p v-else-if="store.items.length === 0" class="row__meta">No roadmaps yet.</p>

            <ul v-if="!store.loading && !store.error" class="rows">
                <li v-for="r in store.items" :key="r.id" :class="['fold', { 'fold--open': store.openId === r.id }]">
                    <button
                        type="button"
                        class="row row--stack row--link"
                        :class="{ 'row--changed': live.isChanged(slug, `roadmap:${r.id}`) }"
                        :aria-expanded="store.openId === r.id ? 'true' : 'false'"
                        data-roadmap
                        @click="select(store.openId === r.id ? null : r.id)"
                    >
                        <span class="row__head">
                            <span class="row__title">{{ r.name }}</span>
                            <span v-if="r.chosen" class="badge">Chosen</span>
                        </span>
                        <span class="row__meta">{{ meta(r) }}</span>
                    </button>
                    <div v-if="store.openId === r.id" class="fold__body" @click="closeOnBody">
                        <RoadmapDetail :key="r.id" :slug="slug" :roadmap="r" />
                    </div>
                </li>
            </ul>
        </section>

        <!-- A new roadmap opens. -->
        <RoadmapDialog v-if="store.dialog === 'new'" @saved="select($event.id)" @close="store.show(null)" />
    </div>
</template>

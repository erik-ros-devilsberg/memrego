<script setup>
import { computed, reactive } from 'vue';
import { dayDate, shortDate } from '../../../shared/dates.js';
import { DELETED_USER } from '../../../shared/text.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import CommentThread from '../../comments/components/CommentThread.vue';
import IconButton from '../../../shared/components/IconButton.vue';
import { useRoadmapsStore } from '../stores/roadmaps.js';
import MilestoneDialog from './MilestoneDialog.vue';
import RoadmapDialog from './RoadmapDialog.vue';

// The open roadmap's body: its description, its actions (Choose for a product
// owner, edit and delete for a writer), then two tabs: its milestones in order
// (each title opens its dialog and says when it was reached; a reached box,
// move up and remove for a writer, and "Add milestone") and its comment thread. The tabs are `v-if` panels: only one
// thread is open at a time (the comments store holds one), and a milestone's
// thread opens from the Milestones tab. Dialogs open through the store's `dialog`.
const props = defineProps({
    slug: { type: String, required: true },
    roadmap: { type: Object, required: true },
});

const store = useRoadmapsStore();
const can = computed(() => props.roadmap.can ?? {});

// The milestone the open milestone dialog shows (null: a new one).
const milestoneDialog = computed(() => (store.dialog && typeof store.dialog === 'object' ? store.dialog : null));
const dialogMilestone = computed(() => (milestoneDialog.value?.milestone ? store.findMilestone(milestoneDialog.value.milestone) : null));

// The tab shown, the milestone waiting on its remove confirmation, and
// whether a write is being sent.
const state = reactive({ tab: 'milestones', removing: null, busy: false });

async function act(call, failure) {
    state.busy = true;
    store.fail(null);
    try {
        await call();
    } catch {
        store.fail(failure);
    } finally {
        state.busy = false;
    }
}

const choose = () => act(() => (props.roadmap.chosen ? store.unchoose(props.roadmap.id) : store.choose(props.roadmap.id)), 'Could not change the chosen roadmap.');
const destroy = () => act(async () => {
    store.show(null);
    await store.destroy(props.roadmap.id);
}, 'Could not delete the roadmap.');
const setReached = (milestone, event) => act(async () => {
    try {
        await store.updateMilestone(milestone.id, { reached: event.target.checked });
    } catch (e) {
        event.target.checked = milestone.reached;
        throw e;
    }
}, 'Could not change whether the milestone is reached.');
const moveUp = (milestone) => act(() => store.moveMilestone(milestone.id, -1), 'Could not move the milestone.');
const remove = () => {
    const milestone = state.removing;
    state.removing = null;
    return act(() => store.removeMilestone(milestone.id), 'Could not remove the milestone.');
};

function details(milestone) {
    return [
        milestone.target_date ? dayDate(milestone.target_date) : 'No target date',
        milestone.reached ? `Reached ${shortDate(milestone.reached_at)}` : null,
        milestone.comment_count ? `${milestone.comment_count} comment${milestone.comment_count === 1 ? '' : 's'}` : null,
    ].filter(Boolean).join(' · ');
}
</script>

<template>
    <div class="stack">
        <p class="row__meta">
            <template v-if="roadmap.chosen">Chosen · </template>by {{ roadmap.created_by_name ?? DELETED_USER }}
        </p>
        <p v-if="roadmap.description" class="prose">{{ roadmap.description }}</p>
        <p v-else class="row__meta">No description yet.</p>

        <div v-if="can.choose || can.update || can.delete" class="action-group">
            <button v-if="can.choose" type="button" class="btn" :disabled="state.busy" @click="choose">{{ roadmap.chosen ? 'Unchoose' : 'Choose' }}</button>
            <IconButton v-if="can.update" icon="edit" label="Edit roadmap" @click="store.show('edit')" />
            <IconButton v-if="can.delete" icon="delete" label="Delete roadmap" @click="store.show('delete')" />
        </div>
        <p v-if="store.failure" class="field__error" role="alert">{{ store.failure }}</p>

        <nav class="tabs" role="tablist" aria-label="Milestones or comments">
            <button
                type="button"
                role="tab"
                :class="['tabs__tab', { 'tabs__tab--active': state.tab === 'milestones' }]"
                :aria-selected="state.tab === 'milestones' ? 'true' : 'false'"
                @click="state.tab = 'milestones'"
            >Milestones <span v-if="roadmap.milestones.length" class="badge badge--count">{{ roadmap.milestones.length }}</span></button>
            <button
                type="button"
                role="tab"
                :class="['tabs__tab', { 'tabs__tab--active': state.tab === 'comments' }]"
                :aria-selected="state.tab === 'comments' ? 'true' : 'false'"
                @click="state.tab = 'comments'"
            >Comments <span v-if="roadmap.comment_count" class="badge badge--count">{{ roadmap.comment_count }}</span></button>
        </nav>

        <CommentThread v-if="state.tab === 'comments'" :slug="slug" type="roadmap" :owner="roadmap.id" :version="roadmap.updated_at" />

        <p v-if="state.tab === 'milestones' && roadmap.milestones.length === 0 && !can.update" class="row__meta">No milestones yet.</p>
        <ul v-if="state.tab === 'milestones'" class="rows">
            <li v-for="(m, index) in roadmap.milestones" :key="m.id" class="row" data-milestone>
                <span class="row__main">
                    <button type="button" class="row__title" @click="store.show({ milestone: m.id })">{{ m.title }}</button>
                    <span class="row__meta">{{ details(m) }}</span>
                </span>
                <div v-if="can.update" class="row__end">
                    <label class="checklist__item">
                        <input
                            type="checkbox"
                            :aria-label="`${m.title} reached`"
                            :checked="m.reached"
                            :disabled="state.busy"
                            @change="setReached(m, $event)"
                        />
                        Reached
                    </label>
                    <div class="segmented">
                        <IconButton v-if="index > 0" icon="up" :label="`Move ${m.title} up`" :disabled="state.busy" @click="moveUp(m)" />
                        <IconButton icon="remove" :label="`Remove ${m.title}`" @click="state.removing = m" />
                    </div>
                </div>
            </li>
            <li v-if="can.update">
                <button type="button" class="row row--link row--add" @click="store.show({ milestone: null })">Add milestone</button>
            </li>
        </ul>

        <RoadmapDialog v-if="store.dialog === 'edit'" :roadmap="roadmap" @close="store.show(null)" />
        <MilestoneDialog
            v-if="milestoneDialog && (milestoneDialog.milestone === null || dialogMilestone)"
            :key="milestoneDialog.milestone ?? 'new'"
            :slug="slug"
            :roadmap="roadmap"
            :milestone="dialogMilestone"
            @close="store.show(null)"
        />
        <ConfirmDialog
            v-if="store.dialog === 'delete'"
            title="Delete roadmap"
            :message="`Delete “${roadmap.name}” with its milestones and comments? This cannot be undone.`"
            confirm-label="Delete"
            @confirm="destroy"
            @cancel="store.show(null)"
        />
        <ConfirmDialog
            v-if="state.removing"
            title="Remove milestone"
            :message="`Remove “${state.removing.title}” and its comments? This cannot be undone.`"
            confirm-label="Remove"
            @confirm="remove"
            @cancel="state.removing = null"
        />
    </div>
</template>

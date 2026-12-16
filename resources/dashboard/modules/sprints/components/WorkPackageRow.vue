<script setup>
import { computed, inject, reactive } from 'vue';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { useAuthStore } from '../../auth/stores/auth.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';
import { DELETED_USER } from '../../../shared/text.js';

// One work package in the sprint backlog: its title (which opens the work
// package dialog, where it is read and edited), then status, assignee, repository,
// module tag, checklist progress and comments, and what this viewer may do with it in
// place. Its `can` block decides: claim or release it, move its status (Start
// only when `can.start`: assigned, in a running sprint), delete it
// (behind ConfirmDialog), and while planning, move it to another story.
const props = defineProps({
    sprintSlug: { type: String, required: true },
    workPackage: { type: Object, required: true },
    // The sprint's stories, offered when moving a work package while planning.
    stories: { type: Array, default: () => [] },
    planning: { type: Boolean, default: false },
});

const STATUS_LABELS = { open: 'Open', in_progress: 'In progress', done: 'Done' };

// The next step for a work package, by its status.
const NEXT = {
    open: { action: 'start', label: 'Start', status: 'in_progress' },
    in_progress: { action: 'done', label: 'Done', status: 'done' },
    done: { action: 'reopen', label: 'Reopen', status: 'open' },
};

const store = useWorkPackagesStore();
const auth = useAuthStore();
const project = inject('project', null);
const user = computed(() => auth.user);

const wp = computed(() => props.workPackage);
const can = computed(() => wp.value.can ?? {});
const next = computed(() => {
    const step = NEXT[wp.value.status];
    if (!step || !can.value.change_status) return null;
    return step.status === 'in_progress' && !can.value.start ? null : step;
});

// What the meta line says after the status and assignee.
const details = computed(() => {
    const parts = [];
    // Only worth saying when the project has several to tell apart.
    if (wp.value.repository && project?.value?.repositories?.length > 1) parts.push(wp.value.repository);
    if (wp.value.module) parts.push(wp.value.module);
    const list = wp.value.checklist ?? [];
    if (list.length) parts.push(`${list.filter((item) => item.done).length}/${list.length}`);
    if (wp.value.comment_count) parts.push(`${wp.value.comment_count} ${wp.value.comment_count === 1 ? 'comment' : 'comments'}`);
    return parts;
});

// The row's own state: the story select while moving, the delete
// confirmation, and how the last write went.
const state = reactive({ moving: false, deleting: false, busy: false, error: null });

async function save(write) {
    state.busy = true;
    state.error = null;
    try {
        await write();
        return true;
    } catch {
        state.error = 'Could not save the change. Please try again.';
        return false;
    } finally {
        state.busy = false;
    }
}

const update = (body) => save(() => store.update(props.sprintSlug, wp.value.id, body));
const assign = (userId) => save(() => store.assign(props.sprintSlug, wp.value.id, userId));

async function move(event) {
    if (await update({ story: event.target.value || null })) {
        state.moving = false;
    } else {
        event.target.value = wp.value.story?.slug ?? '';
    }
}

async function remove() {
    state.deleting = false;
    await save(() => store.destroy(props.sprintSlug, wp.value.id));
}
</script>

<template>
    <li class="row" data-work-package>
        <span class="row__main">
            <button type="button" class="row__title" data-title @click="store.show({ id: wp.id })">{{ wp.title }}</button>
            <span class="row__meta"><span class="row__slug">#{{ wp.id }}</span> · {{ [STATUS_LABELS[wp.status] ?? wp.status, wp.assignee?.name ?? (wp.status === 'done' ? DELETED_USER : 'Unassigned'), ...details].join(' · ') }}</span>
        </span>
        <!-- Two joined groups, the words and the icons: on a phone each wraps whole. -->
        <div class="row__end">
        <div v-if="next || (can.claim && user) || can.release" class="segmented">
            <button v-if="next" type="button" class="btn" :disabled="state.busy" :data-action="next.action" @click="update({ status: next.status })">{{ next.label }}</button>
            <button v-if="can.claim && user" type="button" class="btn" :disabled="state.busy" data-action="claim" @click="assign(user.id)">Claim</button>
            <button v-if="can.release" type="button" class="btn" :disabled="state.busy" data-action="release" @click="assign(null)">Release</button>
        </div>
        <div class="segmented">
            <template v-if="planning && can.update">
                <select
                    v-if="state.moving"
                    class="field__select field__select--compact"
                    name="story"
                    :value="wp.story?.slug ?? ''"
                    :aria-label="`Story for ${wp.title}`"
                    @change="move"
                >
                    <option value="">No story</option>
                    <option v-for="s in stories" :key="s.slug" :value="s.slug">{{ s.title }}</option>
                </select>
                <IconButton v-else icon="link" :label="`Move ${wp.title} to another story`" data-action="move-to-another-story" @click="state.moving = true" />
            </template>
            <IconButton v-if="can.delete" icon="delete" :label="`Delete ${wp.title}`" data-action="delete" @click="state.deleting = true" />
        </div>
        </div>
        <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>

        <ConfirmDialog
            v-if="state.deleting"
            title="Delete work package"
            :message="`Delete “${wp.title}”? This cannot be undone.`"
            confirm-label="Delete"
            @confirm="remove"
            @cancel="state.deleting = false"
        />
    </li>
</template>

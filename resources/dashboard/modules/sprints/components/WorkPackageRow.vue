<script setup>
import { computed, ref } from 'vue';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { useAuthStore } from '../../auth/stores/auth.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';

// One work package in the sprint backlog: its text, status and assignee, and
// what this viewer may do with it, all in place. Its `can` block decides: edit
// the text, claim or release it, move its status (Start needs an assignee; the
// API refuses in progress without one), delete it (behind ConfirmDialog), and
// while planning, move it to another story. A stakeholder sees it read-only.
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
    workPackage: { type: Object, required: true },
    // The sprint's stories, offered when moving a work package while planning.
    stories: { type: Array, default: () => [] },
    planning: { type: Boolean, default: false },
});

const STATUS_LABELS = { open: 'Open', in_progress: 'In progress', done: 'Done' };

// The next step for a work package, by its status.
const NEXT = {
    open: { label: 'Start', status: 'in_progress' },
    in_progress: { label: 'Done', status: 'done' },
    done: { label: 'Reopen', status: 'open' },
};

const store = useWorkPackagesStore();
const auth = useAuthStore();
const user = computed(() => auth.user);

const wp = computed(() => props.workPackage);
const can = computed(() => wp.value.can ?? {});
const next = computed(() => {
    const step = NEXT[wp.value.status];
    if (!step || !can.value.change_status) return null;
    return step.status === 'in_progress' && !wp.value.assignee ? null : step;
});

const error = ref(null);
const busy = ref(false);

async function save(write) {
    busy.value = true;
    error.value = null;
    try {
        await write();
        return true;
    } catch {
        error.value = 'Could not save the change. Please try again.';
        return false;
    } finally {
        busy.value = false;
    }
}

const update = (body) => save(() => store.update(props.slug, props.sprintSlug, wp.value.id, body));
const assign = (userId) => save(() => store.assign(props.slug, props.sprintSlug, wp.value.id, userId));

const editing = ref(false);
const draft = ref('');

function startEdit() {
    draft.value = wp.value.text;
    editing.value = true;
}

async function saveText() {
    if (await update({ text: draft.value.trim() })) editing.value = false;
}

const moving = ref(false);

async function move(event) {
    if (await update({ story: event.target.value || null })) {
        moving.value = false;
    } else {
        event.target.value = wp.value.story?.slug ?? '';
    }
}

const deleting = ref(false);

async function remove() {
    deleting.value = false;
    await save(() => store.remove(props.slug, props.sprintSlug, wp.value.id));
}
</script>

<template>
    <li class="row" data-work-package>
        <form v-if="editing" class="inline-form" @submit.prevent="saveText">
            <input
                v-model="draft"
                class="field__input field__input--compact"
                name="text"
                :aria-label="`Text of ${wp.text}`"
                required
            />
            <div class="segmented">
                <button type="button" class="btn" @click="editing = false">Cancel</button>
                <button type="submit" class="btn btn--primary" :disabled="busy || !draft.trim()">Save</button>
            </div>
        </form>
        <template v-else>
            <span class="row__main">
                <span data-text>{{ wp.text }}</span>
                <span class="row__meta">{{ STATUS_LABELS[wp.status] ?? wp.status }} · {{ wp.assignee?.name ?? 'Unassigned' }}</span>
            </span>
            <!-- Two joined groups, the words and the icons: on a phone each wraps whole. -->
            <div class="row__end">
            <div v-if="next || (can.claim && user) || can.release" class="segmented">
                <button v-if="next" type="button" class="btn" :disabled="busy" @click="update({ status: next.status })">{{ next.label }}</button>
                <button v-if="can.claim && user" type="button" class="btn" :disabled="busy" @click="assign(user.id)">Claim</button>
                <button v-if="can.release" type="button" class="btn" :disabled="busy" @click="assign(null)">Release</button>
            </div>
            <div class="segmented">
                <template v-if="planning && can.update">
                    <select
                        v-if="moving"
                        class="field__select field__select--compact"
                        name="story"
                        :value="wp.story?.slug ?? ''"
                        :aria-label="`Story for ${wp.text}`"
                        @change="move"
                    >
                        <option value="">No story</option>
                        <option v-for="s in stories" :key="s.slug" :value="s.slug">{{ s.title }}</option>
                    </select>
                    <IconButton v-else icon="link" :label="`Move ${wp.text} to another story`" @click="moving = true" />
                </template>
                <IconButton v-if="can.update" icon="edit" :label="`Edit ${wp.text}`" @click="startEdit" />
                <IconButton v-if="can.delete" icon="delete" :label="`Delete ${wp.text}`" @click="deleting = true" />
            </div>
            </div>
        </template>
        <p v-if="error" class="field__error" role="alert">{{ error }}</p>

        <ConfirmDialog
            v-if="deleting"
            title="Delete work package"
            :message="`Delete “${wp.text}”? This cannot be undone.`"
            confirm-label="Delete"
            @confirm="remove"
            @cancel="deleting = false"
        />
    </li>
</template>

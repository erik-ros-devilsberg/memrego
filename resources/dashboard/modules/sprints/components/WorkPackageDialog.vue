<script setup>
import { computed, inject, onMounted, reactive } from 'vue';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { useMembersStore } from '../../settings/stores/members.js';
import { DELETED_USER } from '../../../shared/text.js';
import IconButton from '../../../shared/components/IconButton.vue';
import WorkPackageComments from './WorkPackageComments.vue';

// The work package dialog, where a work package is read and edited: its
// title, description, module tag and checklist, and (once it exists) its
// comments. It opens from the row's title, or empty from an add. Opened by the
// work packages store's `dialog`; the draft lives here, so closing discards
// it. A product owner (`can.reassign`) also picks who holds it, a done one
// included (it stays done). Without `can.update` the details read only.
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
    // The sprint's stories, offered for a new work package.
    stories: { type: Array, default: () => [] },
});

const store = useWorkPackagesStore();
const members = useMembersStore();
const project = inject('project', null);

const wp = computed(() => (store.dialog?.id ? store.find(store.dialog.id) : null));
const isNew = computed(() => !store.dialog?.id);
const can = computed(() => (isNew.value ? { update: true } : wp.value?.can ?? {}));
const tags = computed(() => project?.value?.module_tags ?? []);
const repositories = computed(() => project?.value?.repositories ?? []);
// Who may hold work: the project's developers and product owners.
const holders = computed(() => members.items
    .filter((m) => m.role === 'developer' || m.role === 'product-owner'));

const STATUS_LABELS = { open: 'Open', in_progress: 'In progress', done: 'Done' };

// The draft is copied once, when the dialog opens; a pushed change never
// rewrites what is being typed.
const state = reactive({
    tab: 'details',
    form: {
        title: wp.value?.title ?? '',
        description: wp.value?.description ?? '',
        module: wp.value?.module ?? '',
        // New work starts on the project's only repository, if it has just one.
        repository: wp.value?.repository ?? (isNew.value && repositories.value.length === 1 ? repositories.value[0].name : ''),
        story: store.dialog?.story ?? '',
        assignee: wp.value?.assignee?.id ?? '',
        checklist: (wp.value?.checklist ?? []).map((item) => ({ ...item })),
    },
    errors: {},
    error: null,
    busy: false,
});

onMounted(() => {
    if (wp.value?.can?.reassign) members.load(props.slug);
});

const ticked = computed(() => state.form.checklist.filter((item) => item.done).length);

function addItem() {
    state.form.checklist.push({ text: '', done: false });
}

function removeItem(index) {
    state.form.checklist.splice(index, 1);
}

function moveUp(index) {
    const [item] = state.form.checklist.splice(index, 1);
    state.form.checklist.splice(index - 1, 0, item);
}

function close() {
    store.show(null);
}

async function save() {
    state.busy = true;
    state.error = null;
    state.errors = {};
    const body = {
        title: state.form.title.trim(),
        description: state.form.description.trim() || null,
        module: state.form.module || null,
        ...(state.form.repository ? { repository: state.form.repository } : {}),
        checklist: state.form.checklist
            .map((item) => ({ text: item.text.trim(), done: item.done }))
            .filter((item) => item.text),
    };
    try {
        if (isNew.value) {
            await store.create(props.sprintSlug, { ...body, story: state.form.story || null });
        } else {
            // Judged before the update, whose answer replaces the row.
            const assignee = state.form.assignee === '' ? null : Number(state.form.assignee);
            const reassign = wp.value.can?.reassign && assignee !== (wp.value.assignee?.id ?? null);
            const id = wp.value.id;
            await store.update(props.sprintSlug, id, body);
            if (reassign) await store.assign(props.sprintSlug, id, assignee);
        }
        close();
    } catch (e) {
        state.errors = e?.body?.errors ?? {};
        state.error = e?.body?.message ?? 'Could not save the work package. Please try again.';
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="close">
        <div class="modal" role="dialog" aria-modal="true" :aria-label="isNew ? 'New work package' : 'Work package'">
            <button type="button" class="modal__close" aria-label="Close" @click="close">&times;</button>
            <h3 class="modal__heading">{{ isNew ? 'New work package' : 'Work package' }}</h3>
            <p v-if="wp" class="row__meta">
                <span class="row__slug">#{{ wp.id }}</span> · {{ STATUS_LABELS[wp.status] ?? wp.status }} · {{ wp.assignee?.name ?? (wp.status === 'done' ? DELETED_USER : 'Unassigned') }}<template v-if="wp.story"> · Story: {{ wp.story.title }}</template>
            </p>

            <nav v-if="wp" class="tabs" role="tablist" aria-label="Details or comments">
                <button
                    type="button"
                    role="tab"
                    :class="['tabs__tab', { 'tabs__tab--active': state.tab === 'details' }]"
                    :aria-selected="state.tab === 'details' ? 'true' : 'false'"
                    @click="state.tab = 'details'"
                >Details</button>
                <button
                    type="button"
                    role="tab"
                    :class="['tabs__tab', { 'tabs__tab--active': state.tab === 'comments' }]"
                    :aria-selected="state.tab === 'comments' ? 'true' : 'false'"
                    @click="state.tab = 'comments'"
                >Comments <span v-if="wp.comment_count" class="badge badge--count">{{ wp.comment_count }}</span></button>
            </nav>

            <template v-if="state.tab === 'details'">
                <form v-if="can.update" class="form" @submit.prevent="save">
                    <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                    <label class="field">
                        <span class="field__label">Title</span>
                        <input v-model="state.form.title" class="field__input" name="title" required />
                        <span v-if="state.errors.title" class="field__error">{{ state.errors.title[0] }}</span>
                    </label>
                    <label class="field">
                        <span class="field__label">Description</span>
                        <textarea v-model="state.form.description" class="field__input" name="description" rows="5"></textarea>
                        <span v-if="state.errors.description" class="field__error">{{ state.errors.description[0] }}</span>
                    </label>
                    <label v-if="isNew" class="field">
                        <span class="field__label">Story</span>
                        <select v-model="state.form.story" class="field__select" name="story">
                            <option value="">Not linked to a story</option>
                            <option v-for="story in stories" :key="story.slug" :value="story.slug">{{ story.title }}</option>
                        </select>
                    </label>
                    <label v-if="tags.length || state.form.module" class="field">
                        <span class="field__label">Module</span>
                        <select v-model="state.form.module" class="field__select" name="module">
                            <option value="">No module</option>
                            <option v-for="tag in tags" :key="tag" :value="tag">{{ tag }}</option>
                            <!-- A tag since removed from the project still shows on the work package. -->
                            <option v-if="state.form.module && !tags.includes(state.form.module)" :value="state.form.module">{{ state.form.module }}</option>
                        </select>
                        <span v-if="state.errors.module" class="field__error">{{ state.errors.module[0] }}</span>
                    </label>
                    <label v-if="repositories.length" class="field">
                        <span class="field__label">Repository</span>
                        <select v-model="state.form.repository" class="field__select" name="repository" :required="isNew">
                            <option v-if="!state.form.repository" value="">Choose a repository</option>
                            <option v-for="repository in repositories" :key="repository.id" :value="repository.name">{{ repository.name }}</option>
                        </select>
                        <span v-if="state.errors.repository" class="field__error">{{ state.errors.repository[0] }}</span>
                    </label>
                    <label v-if="wp?.can?.reassign" class="field">
                        <span class="field__label">Assignee</span>
                        <select v-model="state.form.assignee" class="field__select" name="assignee">
                            <option v-if="wp.status !== 'done' || !wp.assignee" value="">{{ wp.status === 'done' ? DELETED_USER : 'Unassigned' }}</option>
                            <option v-for="m in holders" :key="m.id" :value="m.id">{{ m.name }}</option>
                        </select>
                        <span v-if="state.errors.user_id" class="field__error">{{ state.errors.user_id[0] }}</span>
                    </label>

                    <fieldset class="checklist">
                        <legend class="field__label">Checklist<template v-if="state.form.checklist.length"> ({{ ticked }} of {{ state.form.checklist.length }})</template></legend>
                        <div v-for="(item, index) in state.form.checklist" :key="index" class="checklist__item">
                            <input v-model="item.done" type="checkbox" :aria-label="`Done: item ${index + 1}`" />
                            <input
                                v-model="item.text"
                                type="text"
                                name="checklist-item"
                                class="checklist__text field__input"
                                :aria-label="`Item ${index + 1}`"
                            />
                            <div class="segmented">
                                <IconButton v-if="index > 0" icon="up" :label="`Move item ${index + 1} up`" @click="moveUp(index)" />
                                <IconButton icon="remove" :label="`Remove item ${index + 1}`" @click="removeItem(index)" />
                            </div>
                        </div>
                        <button type="button" class="btn checklist__add" @click="addItem">Add item</button>
                    </fieldset>

                    <div class="form__actions">
                        <button type="button" class="btn" @click="close">Cancel</button>
                        <button type="submit" class="btn btn--primary" :disabled="state.busy || !state.form.title.trim()">Save</button>
                    </div>
                </form>

                <div v-else-if="wp" class="stack stack--tight">
                    <p class="prose">{{ wp.title }}</p>
                    <p v-if="wp.description" class="prose">{{ wp.description }}</p>
                    <p v-if="wp.module" class="row__meta">Module: {{ wp.module }}</p>
                    <ul v-if="wp.checklist.length" class="prose-list">
                        <li v-for="(item, index) in wp.checklist" :key="index">{{ item.done ? 'Done' : 'To do' }}: {{ item.text }}</li>
                    </ul>
                </div>
            </template>

            <WorkPackageComments v-else-if="wp" :slug="slug" :sprint-slug="sprintSlug" :work-package="wp" />
        </div>
    </div>
</template>

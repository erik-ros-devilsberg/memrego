<script setup>
import { onMounted, reactive } from 'vue';
import AppHeader from '../../../shared/components/AppHeader.vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';
import { useProjectsStore } from '../../projects/stores/projects.js';
import NewTokenDialog from '../components/NewTokenDialog.vue';
import NewTokenSecret from '../components/NewTokenSecret.vue';
import TokenRow from '../components/TokenRow.vue';
import { useOwnTokensStore } from '../stores/ownTokens.js';
import { removeMessage, revokeMessage, saveError } from '../text.js';

// The signed-in person's account page, reached from the account menu: their own
// agent tokens, each with the projects it is on and who sends the sprint to
// review there. They create one here too, for the projects they pick.
const tokens = useOwnTokensStore();
const projects = useProjectsStore();

// The page's own state: the open form, the one-time reveals (plaintext by token
// id, never in the store), what awaits confirmation (a token, and the project to
// take it off, or none to revoke it) and the last failure.
const state = reactive({ creating: false, reveals: {}, pending: null, error: null });

onMounted(() => {
    tokens.load();
    projects.load();
});

const linkable = (token) => projects.active.filter((p) => !token.projects.some((on) => on.slug === p.slug));

async function write(call) {
    state.error = null;
    try {
        await call();
        return true;
    } catch (e) {
        state.error = saveError(e);
        return false;
    }
}

async function create(body) {
    const { token, plainText } = await tokens.create(body);
    state.reveals[token.id] = plainText;
}

async function add(token, event) {
    const project = projects.find(event.target.value);
    event.target.value = '';
    await write(() => tokens.link(token.id, project));
}

// A refused change puts the box back.
async function setHumanSendsToReview(token, project, event) {
    if (!await write(() => tokens.setHumanSendsToReview(token.id, project.slug, event.target.checked))) {
        event.target.checked = project.human_sends_to_review;
    }
}

function confirm() {
    const { token, project } = state.pending;
    state.pending = null;
    return write(() => (project ? tokens.unlink(token.id, project.slug) : tokens.revoke(token.id)));
}
</script>

<template>
    <AppHeader>
        <h1 class="visually-hidden">Account</h1>
    </AppHeader>

    <div class="list-page">
        <section class="card" aria-labelledby="own-tokens">
            <h2 id="own-tokens" class="section-title">Agent tokens</h2>
            <p v-if="tokens.error" class="field__error">Could not load tokens.</p>
            <p v-else-if="!tokens.loaded" class="row__meta">Loading tokens…</p>
            <p v-else-if="!tokens.items.length" class="row__meta">You have no agent tokens yet.</p>
            <ul v-else class="rows">
                <template v-for="token in tokens.items" :key="token.id">
                    <NewTokenSecret v-if="state.reveals[token.id]" :token="token" :secret="state.reveals[token.id]" @done="delete state.reveals[token.id]" />
                    <TokenRow v-else :token="token" :rename="(name) => tokens.rename(token.id, name)">
                        <ul v-if="token.projects.length" class="rows">
                            <li v-for="project in token.projects" :key="project.slug" class="row" :data-token-project="project.slug">
                                <div class="row__main">
                                    <span class="row__title">{{ project.name }}</span>
                                    <label class="checklist__item">
                                        <input
                                            type="checkbox"
                                            name="human_sends_to_review"
                                            :checked="project.human_sends_to_review"
                                            @change="setHumanSendsToReview(token, project, $event)"
                                        />
                                        A human developer sends the sprint to review
                                    </label>
                                </div>
                                <IconButton icon="remove" :label="`Remove from ${project.name}`" data-action="remove-from" @click="state.pending = { token, project }" />
                            </li>
                        </ul>
                        <p v-else class="row__meta">Not on any project: it reaches nothing.</p>
                        <select
                            v-if="linkable(token).length"
                            class="field__select"
                            name="project"
                            :aria-label="`Add ${token.name} to a project`"
                            @change="add(token, $event)"
                        >
                            <option value="">Add to a project…</option>
                            <option v-for="project in linkable(token)" :key="project.slug" :value="project.slug">{{ project.name }}</option>
                        </select>
                        <template #actions>
                            <IconButton icon="delete" label="Revoke token" data-action="revoke-token" @click="state.pending = { token, project: null }" />
                        </template>
                    </TokenRow>
                </template>
            </ul>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <div v-if="tokens.loaded" class="action-group">
                <IconButton icon="add" label="New token" data-action="new-token" @click="state.creating = true" />
            </div>
        </section>
    </div>

    <NewTokenDialog v-if="state.creating" :create="create" :projects="projects.active" @close="state.creating = false" />

    <ConfirmDialog
        v-if="state.pending"
        :title="state.pending.project ? 'Remove from project' : 'Revoke token'"
        :message="state.pending.project ? removeMessage(state.pending.token, state.pending.project.name) : revokeMessage(state.pending.token)"
        :confirm-label="state.pending.project ? 'Remove' : 'Revoke'"
        @confirm="confirm"
        @cancel="state.pending = null"
    />
</template>

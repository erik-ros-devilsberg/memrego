<script setup>
import { computed, onMounted, reactive } from 'vue';
import { useTokensStore } from '../stores/tokens.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';
import TokenRow from '../../tokens/components/TokenRow.vue';
import { useOwnTokensStore } from '../../tokens/stores/ownTokens.js';
import { removeMessage, revokeMessage, saveError } from '../../tokens/text.js';

const props = defineProps({
    slug: { type: String, required: true },
});

// The token rows and the can_link meta are the tokens store's; the component
// keeps only its own state: the inline error, the add dialog, and the token
// awaiting confirmation (to take off the project, or to revoke). A token is
// created, renamed and configured on its owner's account page.
const tokensStore = useTokensStore();
const ownTokens = useOwnTokensStore();

const state = reactive({
    error: null,
    linking: false,
    linkId: '',
    pending: null,
});

onMounted(() => tokensStore.load(props.slug));

// Your own tokens that are not on this project yet.
const linkable = computed(() => ownTokens.items.filter((t) => !tokensStore.find(t.id)));

function openLink() {
    state.error = null;
    state.linkId = '';
    state.linking = true;
    ownTokens.load();
}

async function link() {
    state.error = null;
    try {
        await tokensStore.link(state.linkId);
        state.linking = false;
    } catch (e) {
        state.error = saveError(e);
    }
}

async function confirm() {
    const { token, revoke } = state.pending;
    state.pending = null;
    state.error = null;
    try {
        await (revoke ? tokensStore.revoke(token.id) : tokensStore.unlink(token.id));
    } catch (e) {
        state.error = saveError(e);
    }
}
</script>

<template>
    <div class="project-tokens">
        <p v-if="tokensStore.loading" class="row__meta">Loading tokens…</p>
        <p v-else-if="tokensStore.error" class="field__error">Could not load tokens.</p>

        <template v-else>
            <p v-if="state.error && !state.linking" class="field__error">{{ state.error }}</p>

            <ul v-if="tokensStore.items.length" class="rows">
                <TokenRow
                    v-for="t in tokensStore.items"
                    :key="t.id"
                    :token="t"
                >
                    <template v-if="t.can?.remove" #actions>
                        <IconButton icon="remove" label="Remove from this project" @click="state.pending = { token: t, revoke: false }" />
                        <!-- Someone else's token, as a whole: an admin's. -->
                        <IconButton v-if="t.can.revoke && !t.can.configure" icon="delete" label="Revoke token" @click="state.pending = { token: t, revoke: true }" />
                    </template>
                </TokenRow>
            </ul>
            <p v-else class="row__meta">No agent tokens for this project yet.</p>

            <div v-if="tokensStore.canLink" class="action-group">
                <IconButton icon="add" label="Add one of your tokens" @click="openLink" />
            </div>
        </template>

        <div v-if="state.linking" class="modal-overlay" @click.self="state.linking = false">
            <div class="modal" role="dialog" aria-modal="true" aria-label="Add one of your tokens">
                <button type="button" class="modal__close" aria-label="Close" @click="state.linking = false">&times;</button>
                <h3 class="modal__heading">Add one of your tokens</h3>
                <p class="modal__message">The token can then be used for this project too. You create and manage your tokens on <router-link to="/account">your account page</router-link>.</p>
                <p v-if="ownTokens.error" class="field__error">Could not load tokens.</p>
                <p v-else-if="!ownTokens.loaded" class="row__meta">Loading tokens…</p>
                <p v-else-if="!linkable.length" class="row__meta">You have no other tokens to add.</p>
                <form v-else class="form" @submit.prevent="link">
                    <label class="field">
                        <span class="field__label">Token</span>
                        <select v-model="state.linkId" class="field__select" name="token" required>
                            <option value="" disabled>Choose a token</option>
                            <option v-for="t in linkable" :key="t.id" :value="t.id">{{ t.name }}</option>
                        </select>
                    </label>
                    <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="state.linking = false">Cancel</button>
                        <button type="submit" class="btn btn--primary" :disabled="!state.linkId">Add</button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmDialog
            v-if="state.pending"
            :title="state.pending.revoke ? 'Revoke token' : 'Remove from project'"
            :message="state.pending.revoke ? revokeMessage(state.pending.token) : removeMessage(state.pending.token)"
            :confirm-label="state.pending.revoke ? 'Revoke' : 'Remove'"
            @confirm="confirm"
            @cancel="state.pending = null"
        />
    </div>
</template>

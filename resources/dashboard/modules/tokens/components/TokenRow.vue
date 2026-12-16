<script setup>
import { reactive } from 'vue';
import IconButton from '../../../shared/components/IconButton.vue';
import { saveError } from '../text.js';

// One agent token as a row, on the account page and on a project's Agent tokens
// tab: its name with its buttons beside it (the `actions` slot), then what it is
// for, its owner and dates, then what the page adds (the default slot). Given
// `rename`, its owner renames it in place: the name is the agent's, shown in
// chat and comments.
const props = defineProps({
    token: { type: Object, required: true },
    rename: { type: Function, default: null }, // (name) => Promise
});

const state = reactive({ renaming: false, draft: '', error: null });

function start() {
    state.error = null;
    state.draft = props.token.name;
    state.renaming = true;
}

async function save() {
    const name = state.draft.trim();
    if (!name) {
        return;
    }
    state.error = null;
    try {
        await props.rename(name);
        state.renaming = false;
    } catch (e) {
        state.error = saveError(e);
    }
}

const formatDate = (value) => (value ? new Date(value).toLocaleDateString() : '');
</script>

<template>
    <li class="row row--stack">
        <form v-if="state.renaming" class="form" aria-label="Rename token" @submit.prevent="save">
            <input v-model="state.draft" class="field__input" name="name" aria-label="New agent name" maxlength="255" required>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <div class="form__actions">
                <button type="button" class="btn" data-action="cancel" @click="state.renaming = false">Cancel</button>
                <button type="submit" class="btn btn--primary" :disabled="!state.draft.trim()" data-action="save">Save</button>
            </div>
        </form>
        <template v-else>
            <div class="row__head">
                <span class="row__title">{{ token.name }}</span>
                <div v-if="(rename && token.can?.rename) || $slots.actions" class="segmented">
                    <IconButton v-if="rename && token.can?.rename" icon="edit" label="Rename token" data-action="rename-token" @click="start" />
                    <slot name="actions" />
                </div>
            </div>
            <span v-if="token.description" class="row__meta">{{ token.description }}</span>
            <span class="row__meta">
                {{ token.owner?.name }} · created {{ formatDate(token.created_at) }}<template v-if="token.expires_at"> · expires {{ formatDate(token.expires_at) }}</template> · last used {{ token.last_used_at ? formatDate(token.last_used_at) : 'never' }}
            </span>
            <slot />
        </template>
    </li>
</template>

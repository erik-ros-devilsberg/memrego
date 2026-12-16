<script setup>
import { computed, onMounted, reactive } from 'vue';
import { storeToRefs } from 'pinia';
import AppHeader from '../../../shared/components/AppHeader.vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import { PALETTE, useInstallationStore } from '../stores/installation.js';

// The admin's Installation page, reached from the account menu: the brand for
// the whole installation. The logo (raster, shown in the header and on the
// sign-in page; Remove behind a confirmation) and the five brand colours, each
// Default or Set; Save sends the whole palette, Reset all clears it. Then the
// DBADB licence: whether it is active and through when, and for an admin Remove
// (behind a confirmation); getting one is the licence bar's job. Someone who
// may not change it reads it.
const installation = useInstallationStore();
const { palette, logo, license, can, loaded, error } = storeToRefs(installation);

// The page's own state: the colours being edited (only the set ones), the
// colour each picker shows for a default (read from the page when it opens),
// and how the last writes went.
const state = reactive({
    draft: {},
    shown: {},
    saving: false,
    saved: false,
    paletteError: null,
    logoBusy: false,
    logoError: null,
    confirmingRemove: false,
    confirmingRemoveLicense: false,
    licenseError: null,
});

const licenseStatus = computed(() => {
    if (license.value?.active) return `Licensed through ${license.value.expires_on}.`;
    return license.value?.expires_on ? `Expired on ${license.value.expires_on}.` : 'No licence.';
});

async function removeLicense() {
    state.confirmingRemoveLicense = false;
    state.licenseError = null;
    try {
        await installation.removeLicense();
    } catch {
        state.licenseError = 'Could not remove the licence. Please try again.';
    }
}

// Each colour by what it paints; the token names are the stored ones.
const NAMES = {
    'pitch-black': 'Text',
    'pale-oak': 'Highlight',
    'rosy-copper': 'Danger button',
    'oak-brown': 'Primary button',
};
const label = (name) => NAMES[name];

function startEditing() {
    state.draft = { ...palette.value };
    const computed = getComputedStyle(document.documentElement);
    state.shown = Object.fromEntries(PALETTE.map((name) => [name, state.draft[name] ?? (computed.getPropertyValue(`--${name}`).trim() || '#000000')]));
}

function pick(name, hex) {
    state.draft[name] = hex.toLowerCase();
    state.shown[name] = hex.toLowerCase();
    state.saved = false;
}

function reset(name) {
    delete state.draft[name];
    state.saved = false;
}

function resetAll() {
    state.draft = {};
    state.saved = false;
}

async function save() {
    state.saving = true;
    state.saved = false;
    state.paletteError = null;
    try {
        await installation.savePalette({ ...state.draft });
        startEditing();
        state.saved = true;
    } catch {
        state.paletteError = 'Could not save the colours. Please try again.';
    } finally {
        state.saving = false;
    }
}

async function logoWrite(call, failure) {
    state.logoBusy = true;
    state.logoError = null;
    try {
        await call();
    } catch {
        state.logoError = failure;
    } finally {
        state.logoBusy = false;
    }
}

function onPick(event) {
    const [file] = event.target.files ?? [];
    event.target.value = '';
    if (file) {
        logoWrite(() => installation.uploadLogo(file), `Could not upload the logo. It must be a JPEG, PNG or WebP of at most ${installation.imageMaxMb} MB.`);
    }
}

function removeLogo() {
    state.confirmingRemove = false;
    logoWrite(() => installation.removeLogo(), 'Could not remove the logo. Please try again.');
}

onMounted(async () => {
    await installation.load();
    startEditing();
});
</script>

<template>
    <AppHeader>
        <h1 class="visually-hidden">Installation</h1>
    </AppHeader>

    <div class="list-page stack">
        <p v-if="error" class="field__error">Could not load the installation.</p>
        <p v-else-if="!loaded" class="row__meta">Loading the installation…</p>
        <template v-else>
            <p v-if="!can.update" class="row__meta">Only an admin changes the brand.</p>

            <section class="card stack" aria-label="Logo">
                <h2 class="section-title">Logo</h2>
                <img v-if="logo" data-logo :src="logo.url" alt="Logo" height="64" />
                <p v-else class="row__meta">The Memrego logo.</p>
                <div v-if="can.update" class="action-group">
                    <label class="btn">
                        Upload logo
                        <input class="visually-hidden" type="file" accept="image/jpeg,image/png,image/webp" aria-label="Upload logo" :disabled="state.logoBusy" @change="onPick" />
                    </label>
                    <button v-if="logo" type="button" class="btn" :disabled="state.logoBusy" data-action="remove-logo" @click="state.confirmingRemove = true">Remove logo</button>
                </div>
                <p v-if="can.update" class="row__meta">JPEG, PNG or WebP, at most {{ installation.imageMaxMb }} MB. It shows in the header and on the sign-in page.</p>
                <p v-if="state.logoError" class="field__error" role="alert">{{ state.logoError }}</p>
            </section>

            <section class="card stack" aria-label="Colours">
                <h2 class="section-title">Colours</h2>
                <ul class="rows">
                    <li v-for="name in PALETTE" :key="name" class="row" :data-colour="name">
                        <span class="row__main">
                            <span class="row__title">{{ label(name) }}</span>
                            <span class="row__meta">{{ (can.update ? state.draft[name] : palette[name]) ? 'Set' : 'Default' }}</span>
                        </span>
                        <span v-if="can.update" class="row__end">
                            <button v-if="state.draft[name]" type="button" class="btn" data-action="reset" @click="reset(name)">Reset</button>
                            <input
                                type="color"
                                :value="state.shown[name]"
                                :aria-label="label(name)"
                                @input="pick(name, $event.target.value)"
                            />
                        </span>
                    </li>
                </ul>
                <form v-if="can.update" class="form" @submit.prevent="save">
                    <p v-if="state.paletteError" class="field__error" role="alert">{{ state.paletteError }}</p>
                    <div class="form__actions">
                        <p v-if="state.saved" class="form__saved" role="status">Saved.</p>
                        <button type="button" class="btn" data-action="reset-all" @click="resetAll">Reset all</button>
                        <button type="submit" class="btn btn--primary" :disabled="state.saving" data-action="save">Save</button>
                    </div>
                </form>
            </section>

            <section class="card stack" aria-label="Licence" data-panel="licence">
                <h2 class="section-title">Licence</h2>
                <p class="row__meta">{{ licenseStatus }}</p>
                <div v-if="can.update && license?.expires_on" class="action-group">
                    <button type="button" class="btn" data-action="remove-licence" @click="state.confirmingRemoveLicense = true">Remove licence</button>
                </div>
                <p v-if="state.licenseError" class="field__error" role="alert">{{ state.licenseError }}</p>
            </section>
        </template>
    </div>

    <ConfirmDialog
        v-if="state.confirmingRemove"
        title="Remove logo"
        message="Remove the logo? The Memrego logo shows again."
        confirm-label="Remove"
        @confirm="removeLogo"
        @cancel="state.confirmingRemove = false"
    />

    <ConfirmDialog
        v-if="state.confirmingRemoveLicense"
        title="Remove licence"
        message="Remove the licence? The reminder shows again on every page."
        confirm-label="Remove"
        @confirm="removeLicense"
        @cancel="state.confirmingRemoveLicense = false"
    />
</template>

<script setup>
import { computed, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../../auth/stores/auth.js';
import { useInstallationStore } from '../stores/installation.js';

// The DBADB reminder: a quiet strip above every signed-in page while the
// installation has no active license. Get a license opens a dialog to pay
// 10 euro a year (a test payment for now) or to enter a code, for those who
// paid another way or got a waiver. Anyone signed in may do either; the strip
// goes once the answer says the license is active.
const auth = useAuthStore();
const installation = useInstallationStore();

const shown = computed(() => Boolean(auth.user) && installation.unlicensed);
const message = computed(() => (installation.license?.expires_on
    ? `This installation's Memrego license expired on ${installation.license.expires_on}. It is 10 euro a year.`
    : 'This installation has no Memrego license. It is 10 euro a year.'));

// The bar's own state: the open dialog, the code being typed, the write in
// flight and why the last one failed.
const state = reactive({ open: false, code: '', busy: false, error: null });

function open() {
    state.code = '';
    state.error = null;
    state.open = true;
}

async function write(call, fallback) {
    state.busy = true;
    state.error = null;
    try {
        await call();
        state.open = false;
    } catch (e) {
        state.error = e instanceof ApiError && e.body?.errors?.code ? e.body.errors.code[0] : fallback;
    } finally {
        state.busy = false;
    }
}

const pay = () => write(() => installation.payLicense(), 'The payment did not go through. Please try again.');
const enter = () => write(() => installation.enterLicense(state.code), 'Could not use this code. Please try again.');
</script>

<template>
    <div v-if="shown" class="notice-bar" role="note">
        <span>{{ message }}</span>
        <button type="button" class="btn" @click="open">Get a license</button>
    </div>

    <div v-if="state.open" class="modal-overlay" @click.self="state.open = false">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Get a license">
            <button type="button" class="modal__close" aria-label="Close" @click="state.open = false">&times;</button>
            <h3 class="modal__heading">Get a license</h3>
            <div class="stack">
                <p class="prose">
                    Memrego is open source under the DBADB license: use it freely, and pay 10 euro a year
                    for it. One license covers this installation.
                </p>
                <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                <div class="action-group">
                    <button type="button" class="btn btn--primary" :disabled="state.busy" @click="pay">Pay 10 euro</button>
                </div>
                <p class="row__meta">This is a test payment: nothing is charged.</p>
                <form class="form" @submit.prevent="enter">
                    <label class="field">
                        <span class="field__label">License code</span>
                        <input v-model="state.code" class="field__input" name="code" maxlength="64" required autocomplete="off">
                    </label>
                    <p class="row__meta">Paid another way, or got a waiver? Enter the code you received.</p>
                    <div class="form__actions">
                        <button type="submit" class="btn" :disabled="state.busy">Use code</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

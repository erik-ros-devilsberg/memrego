<script setup>
import { computed, reactive } from 'vue';
import CodeBlock from '../../../shared/components/CodeBlock.vue';
import { useAuthStore } from '../../auth/stores/auth.js';
import { buyUrl } from '../license.js';
import { useInstallationStore } from '../stores/installation.js';
import LicenseForm from './LicenseForm.vue';

// The DBADB reminder: a quiet strip above every signed-in page while the
// installation has no active licence. Get a licence opens a dialog with the
// installation code and the way to the website's purchase page, or the form
// for someone who already has a licence code (a system without internet).
// Anyone signed in may do either; the strip goes once the answer says the
// licence is active.
const auth = useAuthStore();
const installation = useInstallationStore();

const shown = computed(() => Boolean(auth.user) && installation.unlicensed);
const message = computed(() => (installation.license?.expires_on
    ? `This installation's Memrego licence expired on ${installation.license.expires_on}. It is 10 euro a year.`
    : 'This installation has no Memrego licence. It is 10 euro a year.'));

// The bar's own state: the open dialog, whether its form is open, and whether
// the installation code failed to load.
const state = reactive({ open: false, entering: false, failed: false });

async function open() {
    Object.assign(state, { open: true, entering: false, failed: false });
    try {
        await installation.loadCode();
    } catch {
        state.failed = true;
    }
}
</script>

<template>
    <div v-if="shown" class="notice-bar" role="note">
        <span>{{ message }}</span>
        <button type="button" class="btn" @click="open">Get a licence</button>
    </div>

    <div v-if="state.open" class="modal-overlay" @click.self="state.open = false">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Get a licence">
            <button type="button" class="modal__close" aria-label="Close" @click="state.open = false">&times;</button>
            <h3 class="modal__heading">Get a licence</h3>
            <div class="stack">
                <p class="prose">Memrego is open source under the DBADB licence: 10 euro a year for this installation. You buy the licence on the Memrego website, for this installation code:</p>
                <p v-if="state.failed" class="field__error" role="alert">Could not load the installation code. Please try again.</p>
                <template v-else-if="installation.code">
                    <CodeBlock :code="installation.code" label="Installation code" />
                    <div class="action-group">
                        <a class="btn btn--primary" :href="buyUrl(installation.code)" target="_blank" rel="noopener">Buy a licence</a>
                        <button v-if="!state.entering" type="button" class="btn" @click="state.entering = true">I have a code</button>
                    </div>
                    <p class="row__meta">No internet here? Open memrego.eu/buy-licence on another device and type the installation code.</p>
                    <LicenseForm v-if="state.entering" @licensed="state.open = false" />
                </template>
                <p v-else class="row__meta">Loading the installation code…</p>
            </div>
        </div>
    </div>
</template>

<script setup>
import { onMounted, reactive, useTemplateRef } from 'vue';
import { useRoute } from 'vue-router';
import AppHeader from '../../../shared/components/AppHeader.vue';
import LicenseForm from '../components/LicenseForm.vue';
import { useInstallationStore } from '../stores/installation.js';

// Where the Memrego website sends the buyer's browser back to, with the licence
// in the address (`?licence_code=&licence_date=`). The licence is stored at
// once, through the same form someone types it in, so a refusal shows there.
const route = useRoute();
const installation = useInstallationStore();
const form = useTemplateRef('form');
const state = reactive({ licensed: false });

const given = (name) => (typeof route.query[name] === 'string' ? route.query[name] : '');
const code = given('licence_code');
const date = given('licence_date');

onMounted(() => {
    if (code && date) {
        form.value.submit();
    }
});
</script>

<template>
    <AppHeader>
        <h1 class="visually-hidden">Licence</h1>
    </AppHeader>

    <div class="list-page">
        <section class="card stack" aria-label="Licence" data-panel="licence">
            <h2 class="section-title">Licence</h2>
            <template v-if="state.licensed">
                <p class="prose" role="status">Thank you. This installation is licensed through {{ installation.license.expires_on }}.</p>
                <div class="action-group">
                    <router-link class="btn btn--primary" to="/">Go to the overview</router-link>
                </div>
            </template>
            <LicenseForm v-else ref="form" :code="code" :date="date" @licensed="state.licensed = true" />
        </section>
    </div>
</template>

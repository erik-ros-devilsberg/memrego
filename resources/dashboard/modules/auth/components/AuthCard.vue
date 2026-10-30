<script setup>
import { useInstallationStore } from '../../installation/stores/installation.js';

// The frame of every auth screen (sign in, two-factor check and setup, forgot
// and reset password): the logo over one narrow card, centred. The logo is the
// installation's when an admin set one (the shell carries it, so it shows
// before anyone signs in), kept 96px high at its own width.
defineOptions({ name: 'AuthCard' });

const installation = useInstallationStore();
</script>

<template>
    <div class="list-page list-page--narrow">
        <img v-if="installation.logoUrl" :src="installation.logoUrl" alt="Memrego" height="96" />
        <!-- Bound as a string: a static src would make Vite import the file from
             the source tree; the logo is served from public/. -->
        <img v-else :src="'/logo/memrego-logo-756x756.webp'" alt="Memrego" width="96" height="96" />
        <slot />
    </div>
</template>

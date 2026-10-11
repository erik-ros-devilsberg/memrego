<script setup>
// The frame of every auth screen (sign in, two-factor check and setup, forgot
// and reset password): the Memrego logo over one narrow card, centred.
defineOptions({ name: 'AuthCard' });
</script>

<template>
    <div class="list-page list-page--narrow">
        <!-- Bound as a string: a static src would make Vite import the file from
             the source tree; the logo is served from public/. -->
        <img :src="'/logo/memrego-logo-756x756.webp'" alt="Memrego" width="96" height="96" />
        <slot />
    </div>
</template>

<script setup>
const props = defineProps({
    user: { type: Object, default: null },
});

function logout() {
    const form = document.getElementById('dashboard-logout-form');
    if (form) form.submit();
}
</script>

<template>
    <div class="dashboard-shell">
        <header class="dashboard-shell__header">
            <div class="dashboard-shell__brand">Devilsberg Central Planning</div>
            <nav class="dashboard-shell__nav">
                <router-link to="/">Overview</router-link>
                <router-link to="/projects">Projects</router-link>
            </nav>
            <div class="dashboard-shell__user">
                <span v-if="props.user">{{ props.user.name }}</span>
                <button type="button" class="dashboard-shell__logout" @click="logout">Log out</button>
            </div>
        </header>

        <main class="dashboard-shell__main">
            <router-view />
        </main>
    </div>
</template>

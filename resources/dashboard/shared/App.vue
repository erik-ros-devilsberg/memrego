<script setup>
import { watch } from 'vue';
import { useAuthStore } from '../modules/auth/stores/auth.js';
import LicenseBar from '../modules/installation/components/LicenseBar.vue';
import { useProjectsStore } from '../modules/projects/stores/projects.js';
import { onLiveConnection, onLiveEvent, startLive, stopLive } from './live.js';
import { useLiveEventsStore } from '../modules/live/stores/liveEvents.js';

// The page frame. The header's project switcher and the Overview both read the
// shared projects store; load it once someone is signed in (the store de-dupes
// with Overview's load). Who is signed in lives in the auth store. The live
// connection (live.js) is open exactly while someone is signed in.
// Every pushed change goes into the header's event log, which is emptied when
// the user signs out, and to the projects store, which takes the changes about
// projects whatever project is open (the project layout takes the rest). The
// connection's state goes to the event log too, so it can say it is offline.
// Above every page, the license reminder while the installation has none.
const auth = useAuthStore();
const projectsStore = useProjectsStore();
const liveEvents = useLiveEventsStore();
onLiveEvent((event) => {
    liveEvents.receive(event);
    (event.changes ?? []).forEach((change) => projectsStore.take(change));
});
onLiveConnection((state) => liveEvents.connectionChanged(state));
watch(() => auth.user?.id, (id) => {
    if (id) {
        projectsStore.load();
        startLive(id);
    } else {
        stopLive();
        liveEvents.clear();
    }
}, { immediate: true });

// The signed-in person's colour mode (base.css switches the tokens on it); light
// for nobody. The shell already opens in it, so a dark page never flashes light.
watch(() => auth.user?.colour_mode ?? 'light', (mode) => {
    document.documentElement.dataset.colourMode = mode;
}, { immediate: true });

// The signed-in person's theme (base.css maps the 2027 palette on it); the
// original for nobody. The shell already opens in it, so it never flashes.
watch(() => auth.user?.theme ?? 'original', (theme) => {
    document.documentElement.dataset.theme = theme;
}, { immediate: true });
</script>

<template>
    <div class="dashboard-shell">
        <LicenseBar />
        <main class="dashboard-shell__main">
            <!-- Keyed by project so moving to another project remounts the view
                 and the old project's data never stays on screen. Within one
                 project the layout stays mounted while its menu pages change;
                 other routes fall back to their path. -->
            <router-view :key="$route.params.slug ?? $route.path" />
        </main>
    </div>
</template>

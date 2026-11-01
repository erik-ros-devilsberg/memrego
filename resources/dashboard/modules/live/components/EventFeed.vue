<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, useTemplateRef, watch } from 'vue';
import { useLiveEventsStore } from '../stores/liveEvents.js';

// The header's event log: what changed this session, pushed live (live.js).
// One line shows the latest event, linked to its page, with up/down steps
// through the earlier ones (the project switcher's chevrons, cut in two). When
// the header has no room for the line (a container query in app.css), only a
// bell shows, opening the latest five. A new event jumps the line to it and
// flashes once. Inside a project only its own changes show. When lines leave
// (a request was read), the line keeps the event it showed, or the nearest one.
// Lines wrap, so nothing is cut off. When live updates are not connected the
// feed says so (a pill in the line, the reason first in the bell's list), and
// for a few seconds that they reconnected.
const props = defineProps({
    project: { type: String, default: null },
});

const store = useLiveEventsStore();
const events = computed(() => store.forProject(props.project));

// The feed's own state: which event the line shows (0 is the newest), where
// the bell's list starts, the one flash on arrival, and whether the bell's
// list is open.
const state = reactive({ position: 0, listStart: 0, flashing: false, open: false, reconnected: false });
const PAGE = 5;
const RECONNECTED_FOR = 5000;
const current = computed(() => events.value[state.position] ?? null);
const page = computed(() => events.value.slice(state.listStart, state.listStart + PAGE));

const OFFLINE_BECAUSE = {
    unconfigured: 'this build is not set up for them',
    unavailable: 'the live server cannot be reached',
    dropped: 'the connection dropped',
};

// What the feed says about the connection, if anything: nothing while it first
// connects or is up.
const connection = computed(() => {
    const { status, reason } = store.connection;
    if (status === 'offline') {
        return { label: 'Offline', detail: `Live updates are offline: ${OFFLINE_BECAUSE[reason]}.` };
    }
    if (status === 'connecting' && reason) {
        return { label: 'Reconnecting', detail: 'Live updates are reconnecting.' };
    }
    if (status === 'connected' && state.reconnected) {
        return { label: 'Reconnected', detail: 'Live updates reconnected.' };
    }
    return null;
});

let reconnectedTimer = null;
watch(() => store.connection.reconnectedAt, (at) => {
    clearTimeout(reconnectedTimer);
    state.reconnected = Boolean(at);
    if (at) {
        reconnectedTimer = setTimeout(() => { state.reconnected = false; }, RECONNECTED_FOR);
    }
});

const time = (at) => new Date(at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

function stepLine(older) {
    state.position = Math.max(0, Math.min(state.position + (older ? 1 : -1), events.value.length - 1));
}

function stepList(older) {
    state.listStart = Math.max(0, Math.min(state.listStart + (older ? PAGE : -PAGE), events.value.length - 1));
}

// One flash sequence on arrival: dropping the class and setting it again on
// the next tick replays the animation.
watch(events, async (now, before = []) => {
    if (now.length < before.length) {
        const shown = now.indexOf(before[state.position]);
        state.position = shown >= 0 ? shown : Math.max(0, Math.min(state.position, now.length - 1));
        while (state.listStart > 0 && state.listStart >= now.length) state.listStart -= PAGE;
        return;
    }
    if (now.length === before.length) return;
    state.position = 0;
    state.listStart = 0;
    state.flashing = false;
    await nextTick();
    state.flashing = true;
});

// The bell's list closes on a press outside it or Escape, as the account menu.
const root = useTemplateRef('root');

function onOutside(event) {
    if (!root.value?.contains(event.target)) close();
}

function onKeydown(event) {
    if (event.key === 'Escape') close();
}

function close() {
    state.open = false;
    document.removeEventListener('mousedown', onOutside);
}

function toggle() {
    if (state.open) {
        close();
        return;
    }
    state.open = true;
    document.addEventListener('mousedown', onOutside);
}

onBeforeUnmount(() => {
    close();
    clearTimeout(reconnectedTimer);
});
</script>

<template>
    <div class="event-feed">
        <div class="event-feed__line" :class="{ 'event-feed--flash': state.flashing }" @animationend="state.flashing = false">
            <span v-if="connection" class="badge event-feed__status" role="status" :title="connection.detail">{{ connection.label }}</span>
            <router-link v-if="current" class="event-feed__text" :to="current.href">
                <span class="event-feed__time">{{ time(current.at) }}</span> {{ current.text }}
            </router-link>
            <span v-else class="event-feed__text">No events yet</span>
            <span class="event-feed__position row__meta">{{ current ? `${state.position + 1}/${events.length}` : '' }}</span>
            <span class="event-feed__steps">
                <button type="button" class="event-feed__step" data-feed="newer" aria-label="Newer events" title="Newer" :disabled="state.position === 0" @click="stepLine(false)">
                    <svg viewBox="0 0 24 12" width="16" height="8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9l5-5 5 5" /></svg>
                </button>
                <button type="button" class="event-feed__step" data-feed="older" aria-label="Older events" title="Older" :disabled="state.position >= events.length - 1" @click="stepLine(true)">
                    <svg viewBox="0 12 24 12" width="16" height="8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 15l5 5 5-5" /></svg>
                </button>
            </span>
        </div>
        <div ref="root" class="event-feed__compact" @keydown="onKeydown">
            <button
                type="button"
                class="btn app-header__button event-feed__bell"
                :class="{ 'event-feed--flash': state.flashing }"
                aria-label="Events"
                title="Events"
                aria-haspopup="menu"
                :aria-expanded="state.open ? 'true' : 'false'"
                @click="toggle"
            >
                <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><path d="M4.5 12.5V8a4.5 4.5 0 0 1 9 0v4.5l1.2 1.5H3.3zM7.3 15.5a1.8 1.8 0 0 0 3.4 0" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" /></svg>
            </button>
            <div v-if="state.open" class="card menu account-menu__panel event-feed__panel" role="menu" aria-label="Latest events">
                <p v-if="connection" class="menu__item event-feed__item row__meta" role="status">{{ connection.detail }}</p>
                <router-link
                    v-for="event in page"
                    :key="`${event.at}-${event.changes[0].type}-${event.changes[0].id}`"
                    class="menu__item event-feed__item"
                    role="menuitem"
                    :to="event.href"
                    @click="close"
                ><span class="event-feed__time">{{ time(event.at) }}</span> {{ event.text }}</router-link>
                <p v-if="!page.length" class="menu__item event-feed__item row__meta">No events yet</p>
                <div v-if="events.length > PAGE" class="event-feed__foot">
                    <span class="event-feed__position row__meta">{{ state.listStart + 1 }}–{{ state.listStart + page.length }} of {{ events.length }}</span>
                    <span class="event-feed__steps">
                        <button type="button" class="event-feed__step" data-feed="newer" aria-label="Newer events" title="Newer" :disabled="state.listStart === 0" @click="stepList(false)">
                            <svg viewBox="0 0 24 12" width="16" height="8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9l5-5 5 5" /></svg>
                        </button>
                        <button type="button" class="event-feed__step" data-feed="older" aria-label="Older events" title="Older" :disabled="state.listStart + PAGE >= events.length" @click="stepList(true)">
                            <svg viewBox="0 12 24 12" width="16" height="8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 15l5 5 5-5" /></svg>
                        </button>
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>

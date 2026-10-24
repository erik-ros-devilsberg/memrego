<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useLiveEventsStore } from '../stores/liveEvents.js';

// The header's event log: what changed this session, pushed live (live.js).
// One line shows the latest event, linked to its page, with up/down steps
// through the earlier ones (the project switcher's chevrons, cut in two). When
// the header has no room for the line (a container query in app.css), only a
// bell shows, opening the latest five. A new event jumps the line to it and
// flashes once. Inside a project only its own changes show. When lines leave
// (a request was read), the line keeps the event it showed, or the nearest one.
const props = defineProps({
    project: { type: String, default: null },
});

const store = useLiveEventsStore();
const events = computed(() => store.forProject(props.project));

// Which event the line shows (0 is the newest), and where the bell's list starts.
const position = ref(0);
const listStart = ref(0);
const PAGE = 5;
const current = computed(() => events.value[position.value] ?? null);
const page = computed(() => events.value.slice(listStart.value, listStart.value + PAGE));

const time = (at) => new Date(at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

function stepLine(older) {
    position.value = Math.max(0, Math.min(position.value + (older ? 1 : -1), events.value.length - 1));
}

function stepList(older) {
    listStart.value = Math.max(0, Math.min(listStart.value + (older ? PAGE : -PAGE), events.value.length - 1));
}

// One flash sequence on arrival: dropping the class and setting it again on
// the next tick replays the animation.
const flashing = ref(false);
watch(events, async (now, before = []) => {
    if (now.length < before.length) {
        const shown = now.indexOf(before[position.value]);
        position.value = shown >= 0 ? shown : Math.max(0, Math.min(position.value, now.length - 1));
        while (listStart.value > 0 && listStart.value >= now.length) listStart.value -= PAGE;
        return;
    }
    if (now.length === before.length) return;
    position.value = 0;
    listStart.value = 0;
    flashing.value = false;
    await nextTick();
    flashing.value = true;
});

// The bell's list closes on a press outside it or Escape, as the account menu.
const root = ref(null);
const isOpen = ref(false);

function onOutside(event) {
    if (!root.value?.contains(event.target)) close();
}

function onKeydown(event) {
    if (event.key === 'Escape') close();
}

function close() {
    isOpen.value = false;
    document.removeEventListener('mousedown', onOutside);
}

function toggle() {
    if (isOpen.value) {
        close();
        return;
    }
    isOpen.value = true;
    document.addEventListener('mousedown', onOutside);
}

onBeforeUnmount(close);
</script>

<template>
    <div class="event-feed">
        <div class="event-feed__line" :class="{ 'event-feed--flash': flashing }" @animationend="flashing = false">
            <router-link v-if="current" class="event-feed__text" :to="current.href" :title="current.text">
                <span class="event-feed__time">{{ time(current.at) }}</span> {{ current.text }}
            </router-link>
            <span v-else class="event-feed__text">No events yet</span>
            <span class="event-feed__position row__meta">{{ current ? `${position + 1}/${events.length}` : '' }}</span>
            <span class="event-feed__steps">
                <button type="button" class="event-feed__step" data-feed="newer" aria-label="Newer events" title="Newer" :disabled="position === 0" @click="stepLine(false)">
                    <svg viewBox="0 0 24 12" width="16" height="8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9l5-5 5 5" /></svg>
                </button>
                <button type="button" class="event-feed__step" data-feed="older" aria-label="Older events" title="Older" :disabled="position >= events.length - 1" @click="stepLine(true)">
                    <svg viewBox="0 12 24 12" width="16" height="8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 15l5 5 5-5" /></svg>
                </button>
            </span>
        </div>
        <div ref="root" class="event-feed__compact" @keydown="onKeydown">
            <button
                type="button"
                class="btn account-menu__button event-feed__bell"
                :class="{ 'event-feed--flash': flashing }"
                aria-label="Events"
                title="Events"
                aria-haspopup="menu"
                :aria-expanded="isOpen ? 'true' : 'false'"
                @click="toggle"
            >
                <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><path d="M4.5 12.5V8a4.5 4.5 0 0 1 9 0v4.5l1.2 1.5H3.3zM7.3 15.5a1.8 1.8 0 0 0 3.4 0" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" /></svg>
            </button>
            <div v-if="isOpen" class="card menu account-menu__panel event-feed__panel" role="menu" aria-label="Latest events">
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
                    <span class="event-feed__position row__meta">{{ listStart + 1 }}–{{ listStart + page.length }} of {{ events.length }}</span>
                    <span class="event-feed__steps">
                        <button type="button" class="event-feed__step" data-feed="newer" aria-label="Newer events" title="Newer" :disabled="listStart === 0" @click="stepList(false)">
                            <svg viewBox="0 0 24 12" width="16" height="8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9l5-5 5 5" /></svg>
                        </button>
                        <button type="button" class="event-feed__step" data-feed="older" aria-label="Older events" title="Older" :disabled="listStart + PAGE >= events.length" @click="stepList(true)">
                            <svg viewBox="0 12 24 12" width="16" height="8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 15l5 5 5-5" /></svg>
                        </button>
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>

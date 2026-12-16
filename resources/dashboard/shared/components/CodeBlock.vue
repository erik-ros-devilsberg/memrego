<script setup>
import { reactive } from 'vue';

// Commands or lines to copy as they are, with a Copy button: `code` is shown and
// copied exactly.
const props = defineProps({
    code: { type: String, required: true },
    label: { type: String, required: true }, // what it is, for a screen reader
});

const state = reactive({ copied: false });

async function copy() {
    try {
        await navigator.clipboard.writeText(props.code);
        state.copied = true;
    } catch {
        // Clipboard unavailable (e.g. no permission): the text stays on screen
        // so it can still be selected and copied by hand.
    }
}
</script>

<template>
    <div class="secret" role="group" :aria-label="label">
        <pre class="secret__value">{{ code }}</pre>
        <button type="button" class="btn" data-action="copy" @click="copy">{{ state.copied ? 'Copied' : 'Copy' }}</button>
    </div>
</template>

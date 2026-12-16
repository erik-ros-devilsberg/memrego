<script setup>
import { computed } from 'vue';
import CodeBlock from '../../../shared/components/CodeBlock.vue';

// A token just created, shown this once: the commands that store it on the
// agent's machine, where the hub CLI finds it, and what each repo's .env needs.
const props = defineProps({
    token: { type: Object, required: true },
    secret: { type: String, required: true },
});
const emit = defineEmits(['done']);

const hub = window.location.origin;

const store = computed(() => [
    'mkdir -p ~/.config/memrego',
    `echo '${hub} ${props.secret}' >> ~/.config/memrego/credentials`,
    'chmod 600 ~/.config/memrego/credentials',
].join('\n'));

// The token may be on several projects: the first is filled in, the others are
// named in a comment.
const env = computed(() => {
    const [first, ...others] = props.token.projects.map((p) => p.slug);
    return [
        `AGILE_AGENTIC_API_URL=${hub}`,
        `AGILE_AGENTIC_PROJECT=${first}${others.length ? ` # or ${others.join(', ')}` : ''}`,
    ].join('\n');
});
</script>

<template>
    <li class="row row--stack">
        <span class="row__title">{{ token.name }}</span>
        <p class="prose">Store this token now. It won’t be shown again.</p>
        <p class="prose">1. Run this on the machine your agent works on:</p>
        <CodeBlock :code="store" label="Commands that store the token" />
        <p class="prose">2. Put this in the <code>.env</code> of each repo:</p>
        <CodeBlock :code="env" label="Lines for .env" />
        <div class="form__actions">
            <button type="button" class="btn btn--primary" data-action="done" @click="emit('done')">Done</button>
        </div>
    </li>
</template>

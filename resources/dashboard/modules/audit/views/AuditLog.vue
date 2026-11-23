<script setup>
import { onMounted } from 'vue';
import { storeToRefs } from 'pinia';
import AppHeader from '../../../shared/components/AppHeader.vue';
import { useAuditStore } from '../stores/audit.js';

// The admin's audit log, reached from the account menu: the latest security
// events, newest first, each in words (what happened), with who did it (and
// through which token), in which project, and when. Read only.
const auditStore = useAuditStore();
const { items, loaded, error } = storeToRefs(auditStore);

const tokens = (count) => (count === 1 ? '1 token' : `${count} tokens`);
const member = (event) => event.subject_name ?? `user #${event.subject_id}`;

// What happened, in words; an action this page does not know reads as itself.
const SUMMARIES = {
    'token.minted': (e) => `Minted token "${e.details.name}"`,
    'token.revoked': (e) => `Revoked token "${e.details.name}"`,
    'member.added': (e) => `Added ${member(e)} as ${e.details.role}`,
    'member.role_changed': (e) => `Changed ${member(e)} from ${e.details.from} to ${e.details.to}`,
    'member.removed': (e) => `Removed ${member(e)} (was ${e.details.role})`,
    'user.deleted': (e) => `Deleted user #${e.subject_id} (${tokens(e.details.tokens_revoked ?? 0)} revoked)`,
    'license.entered': (e) => `License entered, through ${e.details.expires_on}`,
    'license.paid': (e) => `License paid, through ${e.details.expires_on}`,
    'license.removed': () => 'License removed',
};
const summary = (event) => (SUMMARIES[event.action] ?? (() => event.action))(event);

function who(event) {
    if (event.actor_kind === 'console') {
        return 'Console';
    }
    const name = event.actor?.name ?? 'Deleted user';
    return event.actor_kind === 'token' ? `${name} via token #${event.token_id}` : name;
}

const when = (value) => new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });

onMounted(() => auditStore.load());
</script>

<template>
    <AppHeader>
        <h1 class="visually-hidden">Audit log</h1>
    </AppHeader>

    <div class="list-page">
        <section class="card" aria-label="Audit log">
            <p v-if="error" class="field__error">Could not load the audit log.</p>
            <p v-else-if="!loaded" class="row__meta">Loading the audit log…</p>
            <p v-else-if="items.length === 0" class="row__meta">Nothing recorded yet.</p>
            <ul v-else class="rows">
                <li v-for="event in items" :key="event.id" class="row" data-event>
                    <span class="row__main">
                        <span class="row__title">{{ summary(event) }}</span>
                        <span class="row__meta">
                            {{ who(event) }}<template v-if="event.project"> · {{ event.project.name }}</template> · {{ when(event.created_at) }}
                        </span>
                    </span>
                </li>
            </ul>
        </section>
    </div>
</template>

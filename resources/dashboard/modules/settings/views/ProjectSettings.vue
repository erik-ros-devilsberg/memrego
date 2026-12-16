<script setup>
import { inject, reactive } from 'vue';
import { useRouter } from 'vue-router';
import DefinitionOfDone from '../components/DefinitionOfDone.vue';
import ModuleTags from '../components/ModuleTags.vue';
import Repositories from '../components/Repositories.vue';
import ProjectForm from '../../projects/components/ProjectForm.vue';
import ProjectMembers from '../components/ProjectMembers.vue';
import ProjectTokens from '../components/ProjectTokens.vue';
import TabStrip from '../../../shared/components/TabStrip.vue';

// The project's Settings page: the project form, the team's Definition of Done,
// the module tags and repositories for work packages, its members, and its agent tokens. The project comes from the layout, which has already loaded it.
const props = defineProps({
    slug: { type: String, required: true },
});

const router = useRouter();

const project = inject('project');

const tabs = [
    { key: 'project', label: 'Project' },
    { key: 'definition-of-done', label: 'Definition of Done' },
    { key: 'module-tags', label: 'Module tags' },
    { key: 'repositories', label: 'Repositories' },
    { key: 'members', label: 'Authorisation' },
    { key: 'tokens', label: 'Agent tokens' },
];
// The page's own state: the open tab.
const state = reactive({ tab: 'project' });
function onSaved(updated) {
    // The slug is part of the URL; after a rename, move to the new address
    // and stay on Settings.
    if (updated.slug !== props.slug) {
        router.replace(`/projects/${updated.slug}/settings`);
    }
}
</script>

<template>
    <div class="card list-page">
        <TabStrip v-model="state.tab" :tabs="tabs" label="Settings" />

        <template v-if="state.tab === 'project'">
            <ProjectForm :project="project" @saved="onSaved" />
        </template>

        <DefinitionOfDone v-else-if="state.tab === 'definition-of-done'" :project="project" />

        <ModuleTags v-else-if="state.tab === 'module-tags'" :project="project" />

        <Repositories v-else-if="state.tab === 'repositories'" :project="project" />

        <ProjectMembers v-else-if="state.tab === 'members'" :slug="slug" />

        <ProjectTokens v-else :slug="slug" />
    </div>
</template>

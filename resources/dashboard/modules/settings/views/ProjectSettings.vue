<script setup>
import { inject, reactive } from 'vue';
import { useRouter } from 'vue-router';
import DefinitionOfDone from '../components/DefinitionOfDone.vue';
import ModuleTags from '../components/ModuleTags.vue';
import Repositories from '../components/Repositories.vue';
import ProjectForm from '../../projects/components/ProjectForm.vue';
import ProjectMembers from '../components/ProjectMembers.vue';
import ProjectTokens from '../components/ProjectTokens.vue';

// The project's Settings page: the project form, the team's Definition of Done,
// the module tags and repositories for work packages, its members, and its agent tokens. The project comes from the layout, which has already loaded it.
const props = defineProps({
    slug: { type: String, required: true },
});

const router = useRouter();

const project = inject('project');

const tabs = ['Project', 'Definition of Done', 'Module tags', 'Repositories', 'Authorisation', 'Agent tokens'];
// The page's own state: the open tab.
const state = reactive({ tab: 'Project' });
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
        <nav class="tabs" role="tablist">
            <button
                v-for="tab in tabs"
                :key="tab"
                type="button"
                role="tab"
                class="tabs__tab"
                :class="{ 'tabs__tab--active': state.tab === tab }"
                :aria-selected="state.tab === tab"
                @click="state.tab = tab"
            >{{ tab }}</button>
        </nav>

        <template v-if="state.tab === 'Project'">
            <ProjectForm :project="project" @saved="onSaved" />
        </template>

        <DefinitionOfDone v-else-if="state.tab === 'Definition of Done'" :project="project" />

        <ModuleTags v-else-if="state.tab === 'Module tags'" :project="project" />

        <Repositories v-else-if="state.tab === 'Repositories'" :project="project" />

        <ProjectMembers v-else-if="state.tab === 'Authorisation'" :slug="slug" />

        <ProjectTokens v-else :slug="slug" />
    </div>
</template>

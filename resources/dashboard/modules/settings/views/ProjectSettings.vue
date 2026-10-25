<script setup>
import { inject, ref } from 'vue';
import { useRouter } from 'vue-router';
import DefinitionOfDone from '../components/DefinitionOfDone.vue';
import ModuleTags from '../components/ModuleTags.vue';
import ProjectForm from '../../projects/components/ProjectForm.vue';
import ProjectMembers from '../components/ProjectMembers.vue';
import ProjectTokens from '../components/ProjectTokens.vue';

// The project's Settings page: the project form, the team's Definition of Done,
// the module tags for work packages, its members, and its agent tokens. The project comes from the layout, which has already loaded it.
const props = defineProps({
    slug: { type: String, required: true },
});

const router = useRouter();

const project = inject('project');

const tabs = ['Project', 'Definition of Done', 'Module tags', 'Authorisation', 'Agent tokens'];
const activeTab = ref('Project');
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
                :class="{ 'tabs__tab--active': activeTab === tab }"
                :aria-selected="activeTab === tab"
                @click="activeTab = tab"
            >{{ tab }}</button>
        </nav>

        <template v-if="activeTab === 'Project'">
            <ProjectForm :project="project" @saved="onSaved" />
        </template>

        <DefinitionOfDone v-else-if="activeTab === 'Definition of Done'" :project="project" />

        <ModuleTags v-else-if="activeTab === 'Module tags'" :project="project" />

        <ProjectMembers v-else-if="activeTab === 'Authorisation'" :slug="slug" />

        <ProjectTokens v-else :slug="slug" />
    </div>
</template>

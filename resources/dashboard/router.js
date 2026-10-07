import { createRouter, createWebHistory } from 'vue-router';
import Overview from './views/Overview.vue';
import Projects from './views/Projects.vue';
import ProjectDetail from './views/ProjectDetail.vue';
import ProjectDashboard from './views/ProjectDashboard.vue';
import ProjectRequests from './views/ProjectRequests.vue';
import ProjectSection from './views/ProjectSection.vue';
import ProjectRoadmaps from './views/ProjectRoadmaps.vue';
import ProjectSettings from './views/ProjectSettings.vue';
import StoryEdit from './views/StoryEdit.vue';
import SprintDetail from './views/SprintDetail.vue';

// A single-list project page: the slug from the URL plus which list to show.
const section = (name) => (route) => ({ slug: route.params.slug, section: name });

// Exported so tests can build a memory-history router from the same table.
export const routes = [
    { path: '/', name: 'overview', component: Overview },
    { path: '/projects', name: 'projects', component: Projects },
    // The project layout (header + menu). Every page of a project is a child,
    // and `meta.menu` names the menu item each one lights up.
    {
        path: '/projects/:slug',
        component: ProjectDetail,
        props: true,
        children: [
            { path: '', name: 'project-detail', component: ProjectDashboard, props: true, meta: { menu: 'dashboard' } },
            { path: 'requests', name: 'project-requests', component: ProjectRequests, props: true, meta: { menu: 'requests' } },
            { path: 'stories', name: 'project-stories', component: ProjectSection, props: section('stories'), meta: { menu: 'stories' } },
            { path: 'sprints', name: 'project-sprints', component: ProjectSection, props: section('sprints'), meta: { menu: 'sprints' } },
            { path: 'roadmaps', name: 'project-roadmaps', component: ProjectRoadmaps, props: true, meta: { menu: 'roadmaps' } },
            { path: 'settings', name: 'project-settings', component: ProjectSettings, props: true, meta: { menu: 'settings' } },
            // Full edit view for a single story (story 10).
            { path: 'stories/:storySlug', name: 'story-edit', component: StoryEdit, props: true, meta: { menu: 'stories' } },
            // Sprint review/edit/approve view (story 12).
            { path: 'sprints/:sprintSlug', name: 'sprint-detail', component: SprintDetail, props: true, meta: { menu: 'sprints' } },
        ],
    },
];

export const router = createRouter({
    history: createWebHistory('/dashboard'),
    routes,
});

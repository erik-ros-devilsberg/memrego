import { createRouter, createWebHistory } from 'vue-router';
import Overview from './views/Overview.vue';
import Projects from './views/Projects.vue';
import ProjectDetail from './views/ProjectDetail.vue';
import ProjectDashboard from './views/ProjectDashboard.vue';
import ProjectRequests from './views/ProjectRequests.vue';
import ProjectSprints from './views/ProjectSprints.vue';
import ProjectStories from './views/ProjectStories.vue';
import ProjectRoadmaps from './views/ProjectRoadmaps.vue';
import ProjectSettings from './views/ProjectSettings.vue';
import StoryPage from './views/StoryPage.vue';
import SprintDetail from './views/SprintDetail.vue';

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
            { path: 'stories', name: 'project-stories', component: ProjectStories, props: true, meta: { menu: 'stories' } },
            { path: 'sprints', name: 'project-sprints', component: ProjectSprints, props: true, meta: { menu: 'sprints' } },
            { path: 'roadmaps', name: 'project-roadmaps', component: ProjectRoadmaps, props: true, meta: { menu: 'roadmaps' } },
            { path: 'settings', name: 'project-settings', component: ProjectSettings, props: true, meta: { menu: 'settings' } },
            // The story page: read view, edits in modals.
            { path: 'stories/:storySlug', name: 'story-page', component: StoryPage, props: true, meta: { menu: 'stories' } },
            // Sprint review/edit/approve view (story 12).
            { path: 'sprints/:sprintSlug', name: 'sprint-detail', component: SprintDetail, props: true, meta: { menu: 'sprints' } },
        ],
    },
];

export const router = createRouter({
    history: createWebHistory('/dashboard'),
    routes,
});

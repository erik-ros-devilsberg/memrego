import { createRouter, createWebHistory } from 'vue-router';
import { authRoutes } from '../modules/auth/routes.js';
import Overview from '../modules/projects/views/Overview.vue';
import ArchivedProjects from '../modules/projects/views/ArchivedProjects.vue';
import Projects from '../modules/projects/views/Projects.vue';
import ProjectDetail from '../modules/projects/views/ProjectDetail.vue';
import ProjectDashboard from '../modules/projects/views/ProjectDashboard.vue';
import ProjectRequests from '../modules/requests/views/ProjectRequests.vue';
import ProjectSprints from '../modules/sprints/views/ProjectSprints.vue';
import ProjectStories from '../modules/stories/views/ProjectStories.vue';
import ProjectRoadmaps from '../modules/roadmaps/views/ProjectRoadmaps.vue';
import ProjectSettings from '../modules/settings/views/ProjectSettings.vue';
import ChatPage from '../modules/chat/views/ChatPage.vue';
import StoryPage from '../modules/stories/views/StoryPage.vue';
import SprintDetail from '../modules/sprints/views/SprintDetail.vue';
import Account from '../modules/tokens/views/Account.vue';
import Users from '../modules/users/views/Users.vue';
import Installation from '../modules/installation/views/Installation.vue';
import LicenseReturn from '../modules/installation/views/LicenseReturn.vue';
import AuditLog from '../modules/audit/views/AuditLog.vue';

// Exported so tests can build a memory-history router from the same table.
export const routes = [
    // Signing in (public); the guard in modules/auth keeps everything else behind it.
    ...authRoutes,
    { path: '/', name: 'overview', component: Overview },
    { path: '/archived', name: 'archived-projects', component: ArchivedProjects },
    { path: '/projects', name: 'projects', component: Projects },
    // The signed-in person's own agent tokens (the account menu leads there).
    { path: '/account', name: 'account', component: Account },
    // Every account, for admins (the account menu leads there).
    { path: '/users', name: 'users', component: Users },
    // The installation's brand, for admins (the account menu leads there).
    { path: '/installation', name: 'installation', component: Installation },
    // Where the Memrego website sends the browser back to after buying a licence.
    { path: '/licence', name: 'licence', component: LicenseReturn },
    // The audit trail of security actions, for admins (the account menu leads there).
    { path: '/audit', name: 'audit', component: AuditLog },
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
            // The viewer's chat with their agents, from the header's chat icon (no menu item).
            { path: 'chat', name: 'project-chat', component: ChatPage, props: true, meta: { menu: null } },
            // The story page: read view, edits in modals.
            { path: 'stories/:storySlug', name: 'story-page', component: StoryPage, props: true, meta: { menu: 'stories' } },
            // Sprint review/edit/approve view (story 12).
            { path: 'sprints/:sprintSlug', name: 'sprint-detail', component: SprintDetail, props: true, meta: { menu: 'sprints' } },
        ],
    },
];

export const router = createRouter({
    history: createWebHistory('/'),
    routes,
});

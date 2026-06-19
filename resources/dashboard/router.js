import { createRouter, createWebHistory } from 'vue-router';
import Overview from './views/Overview.vue';
import Projects from './views/Projects.vue';
import ProjectDetail from './views/ProjectDetail.vue';
import StoryEdit from './views/StoryEdit.vue';
import SprintDetail from './views/SprintDetail.vue';

export const router = createRouter({
    history: createWebHistory('/dashboard'),
    routes: [
        { path: '/', name: 'overview', component: Overview },
        { path: '/projects', name: 'projects', component: Projects },
        // Per-project detail body lands in story 08; route stub here so the
        // overview cards' "View" links resolve to a real (placeholder) view.
        { path: '/projects/:slug', name: 'project-detail', component: ProjectDetail, props: true },
        // Full edit view for a single story (story 10).
        { path: '/projects/:slug/stories/:storySlug', name: 'story-edit', component: StoryEdit, props: true },
        // Sprint review/edit/approve view (story 12).
        { path: '/projects/:slug/sprints/:sprintSlug', name: 'sprint-detail', component: SprintDetail, props: true },
    ],
});

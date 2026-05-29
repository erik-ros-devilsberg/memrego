import { createRouter, createWebHistory } from 'vue-router';
import Overview from './views/Overview.vue';
import Projects from './views/Projects.vue';
import ProjectDetail from './views/ProjectDetail.vue';

export const router = createRouter({
    history: createWebHistory('/dashboard'),
    routes: [
        { path: '/', name: 'overview', component: Overview },
        { path: '/projects', name: 'projects', component: Projects },
        // Per-project detail body lands in story 08; route stub here so the
        // overview cards' "View" links resolve to a real (placeholder) view.
        { path: '/projects/:slug', name: 'project-detail', component: ProjectDetail, props: true },
    ],
});

import { createRouter, createWebHistory } from 'vue-router';
import Overview from './views/Overview.vue';
import Projects from './views/Projects.vue';

export const router = createRouter({
    history: createWebHistory('/dashboard'),
    routes: [
        { path: '/', name: 'overview', component: Overview },
        { path: '/projects', name: 'projects', component: Projects },
    ],
});

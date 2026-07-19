import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import { router } from './router.js';

import '../css/app.css';

const boot = window.__DASHBOARD_BOOT__ ?? { user: null };

const app = createApp(App, { user: boot.user });
app.use(createPinia());
app.use(router);
app.mount('#app');

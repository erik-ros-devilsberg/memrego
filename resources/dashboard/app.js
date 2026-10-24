import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './shared/App.vue';
import { router } from './shared/router.js';
import { installAuthGuard } from './modules/auth/guard.js';
import { useAuthStore } from './modules/auth/stores/auth.js';
import { registerServiceWorker } from './shared/pwa.js';

import '../css/app.css';

// Who is signed in comes from the API (modules/auth), never from the page.
const app = createApp(App);
app.use(createPinia());
installAuthGuard(router, useAuthStore());
app.use(router);
app.mount('#app');
registerServiceWorker();

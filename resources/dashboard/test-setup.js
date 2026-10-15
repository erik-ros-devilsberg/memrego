import { beforeEach } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';

// Every test gets a fresh Pinia so store state never leaks between tests, and
// components that use a store resolve it through the active pinia without each
// mount having to install the plugin. Session memory (shared/session.js) starts
// empty too.
beforeEach(() => {
    setActivePinia(createPinia());
    sessionStorage.clear();
});

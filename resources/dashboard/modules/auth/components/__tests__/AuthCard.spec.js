import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import AuthCard from '../AuthCard.vue';
import { useInstallationStore } from '../../../installation/stores/installation.js';

describe('AuthCard.vue', () => {
    it('shows the Memrego logo above its content, in the narrow page column', () => {
        const wrapper = mount(AuthCard, { slots: { default: '<form class="card">Sign in</form>' } });

        expect(wrapper.classes()).toEqual(['list-page', 'list-page--narrow']);
        const logo = wrapper.find('img');
        expect(logo.attributes('src')).toBe('/logo/memrego-logo-756x756.webp');
        expect(logo.attributes('alt')).toBe('Memrego');
        expect(wrapper.find('form').text()).toBe('Sign in');
    });

    it("shows the installation's logo instead when one is set", () => {
        useInstallationStore().logo = { url: '/api/installation/logo?v=logo-abc', width: 400, height: 100 };
        const logo = mount(AuthCard).find('img');

        expect(logo.attributes('src')).toBe('/api/installation/logo?v=logo-abc');
        expect(logo.attributes('height')).toBe('96');
        expect(logo.attributes('width')).toBeUndefined();
    });
});

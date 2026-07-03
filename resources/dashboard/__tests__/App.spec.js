import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import App from '../App.vue';

// The shell renders <router-link> and <router-view>; stub them so the
// component mounts without a real router.
const global = {
    stubs: {
        'router-link': { props: ['to'], template: '<a :href="to"><slot /></a>' },
        'router-view': { template: '<div />' },
    },
};

describe('App shell header', () => {
    it('renders the white Devilsberg logo at 32px in the brand slot', () => {
        const wrapper = mount(App, {
            props: { user: { name: 'Erik' } },
            global,
        });

        const logo = wrapper.find('.dashboard-shell__brand img');
        expect(logo.exists()).toBe(true);
        expect(logo.attributes('src')).toContain('minimal-white');
        expect(logo.attributes('alt')).toMatch(/devilsberg/i);
        expect(logo.attributes('height')).toBe('32');
    });
});

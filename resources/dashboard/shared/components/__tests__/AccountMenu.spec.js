import { describe, it, expect, afterEach, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import AccountMenu from '../AccountMenu.vue';
import { useAuthStore } from '../../../modules/auth/stores/auth.js';

const { leave } = vi.hoisted(() => ({ leave: vi.fn() }));
vi.mock('../../../modules/auth/leave.js', () => ({ leave }));

const user = { name: 'Erik', email: 'erik@example.com', is_admin: false };

function mountMenu(props = {}, provided = user) {
    useAuthStore().user = provided;
    return mount(AccountMenu, {
        props,
        attachTo: document.body,
        global: { stubs: { RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' } } },
    });
}

const toggle = (w) => w.find('button[aria-label="Account"]');
const panel = (w) => w.find('[role="menu"]');

describe('AccountMenu.vue', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    it('starts closed behind a labelled button', () => {
        const wrapper = mountMenu();

        expect(toggle(wrapper).attributes('aria-label')).toBe('Account');
        expect(toggle(wrapper).attributes('aria-expanded')).toBe('false');
        expect(panel(wrapper).exists()).toBe(false);
    });

    it('opens to show who is signed in', async () => {
        const wrapper = mountMenu();
        await toggle(wrapper).trigger('click');

        expect(toggle(wrapper).attributes('aria-expanded')).toBe('true');
        expect(panel(wrapper).text()).toContain('Erik');
        expect(panel(wrapper).text()).toContain('erik@example.com');
    });

    it('shows the role on the current project when there is one', async () => {
        const wrapper = mountMenu({ role: 'product-owner' });
        await toggle(wrapper).trigger('click');

        expect(panel(wrapper).text()).toContain('Product owner on this project');
    });

    it('shows no role line outside a project', async () => {
        const wrapper = mountMenu();
        await toggle(wrapper).trigger('click');

        expect(panel(wrapper).text()).not.toContain('on this project');
    });

    it('logs out and reloads on the sign-in screen, so no data stays behind', async () => {
        const wrapper = mountMenu();
        const auth = useAuthStore();
        auth.signOut = vi.fn(async () => {});
        await toggle(wrapper).trigger('click');
        await panel(wrapper).findAll('button').find((b) => b.text() === 'Log out').trigger('click');
        await new Promise((r) => setTimeout(r));

        expect(auth.signOut).toHaveBeenCalledOnce();
        expect(leave).toHaveBeenCalledWith('/login');
    });

    it('closes on Escape and hands focus back to the button', async () => {
        const wrapper = mountMenu();
        await toggle(wrapper).trigger('click');

        await panel(wrapper).trigger('keydown', { key: 'Escape' });

        expect(panel(wrapper).exists()).toBe(false);
        expect(document.activeElement).toBe(toggle(wrapper).element);
    });

    it('closes on a press outside the menu', async () => {
        const wrapper = mountMenu();
        await toggle(wrapper).trigger('click');

        document.body.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        await wrapper.vm.$nextTick();

        expect(panel(wrapper).exists()).toBe(false);
    });

    it('offers two-factor setup while it is off, not once it is on', async () => {
        const off = mountMenu({}, { ...user, two_factor: false });
        await toggle(off).trigger('click');
        expect(panel(off).find('a[href="/two-factor/setup"]').text()).toBe('Set up two-factor');
        off.unmount();

        const on = mountMenu({}, { ...user, two_factor: true });
        await toggle(on).trigger('click');
        expect(panel(on).find('a[href="/two-factor/setup"]').exists()).toBe(false);
    });
});

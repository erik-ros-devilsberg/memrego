import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import AccountMenu from '../AccountMenu.vue';
import { useAuthStore } from '../../../modules/auth/stores/auth.js';

const { leave } = vi.hoisted(() => ({ leave: vi.fn() }));
vi.mock('../../../modules/auth/leave.js', () => ({ leave }));

const user = { id: 7, name: 'Erik', email: 'erik@example.com', is_admin: false };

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

    it('offers to change the password', async () => {
        const wrapper = mountMenu();
        await toggle(wrapper).trigger('click');
        expect(panel(wrapper).find('a[href="/password"]').text()).toBe('Change password');
    });

    it('leads an admin to the users, installation and audit log pages, and nobody else', async () => {
        const admin = mountMenu({}, { ...user, is_admin: true });
        await toggle(admin).trigger('click');
        expect(panel(admin).find('a[href="/users"]').text()).toBe('Users');
        expect(panel(admin).find('a[href="/audit"]').text()).toBe('Audit log');
        expect(panel(admin).find('a[href="/installation"]').text()).toBe('Installation');

        document.body.innerHTML = '';
        const member = mountMenu();
        await toggle(member).trigger('click');
        expect(panel(member).find('a[href="/users"]').exists()).toBe(false);
        expect(panel(member).find('a[href="/audit"]').exists()).toBe(false);
        expect(panel(member).find('a[href="/installation"]').exists()).toBe(false);
    });

    describe('deleting your own account', () => {
        beforeEach(() => leave.mockClear());

        // Records the delete and answers it with `answer`.
        function mockDelete(answer = { ok: true, status: 204 }) {
            const writes = [];
            document.cookie = 'XSRF-TOKEN=test-token';
            global.fetch = vi.fn(async (url, opts = {}) => {
                writes.push({ method: opts.method, url, body: opts.body ? JSON.parse(opts.body) : null });
                return { json: async () => answer.body ?? null, ...answer };
            });
            return writes;
        }

        const item = (w) => panel(w).findAll('button').find((b) => b.text() === 'Delete my account');
        const confirm = () => document.querySelector('[role="alertdialog"]');
        const confirmButton = () => [...confirm().querySelectorAll('button')].find((b) => b.textContent === 'Delete account');
        const typePassword = async (value) => {
            const input = confirm().querySelector('input[name="password"]');
            input.value = value;
            input.dispatchEvent(new Event('input'));
            await flushPromises();
        };

        it('asks first, then deletes the account and reloads on the sign-in screen', async () => {
            const writes = mockDelete();
            const wrapper = mountMenu();
            await toggle(wrapper).trigger('click');
            await item(wrapper).trigger('click');

            expect(writes).toEqual([]);
            expect(confirm().textContent).toContain('cannot be undone');

            await typePassword('secret');
            confirmButton().click();
            await flushPromises();

            expect(writes).toEqual([{ method: 'DELETE', url: '/api/users/7', body: { password: 'secret' } }]);
            expect(leave).toHaveBeenCalledWith('/login');
        });

        it('keeps the dialog open and says so when the password is wrong', async () => {
            mockDelete({ ok: false, status: 422, body: { errors: { password: ['The password is incorrect.'] } } });
            const wrapper = mountMenu();
            await toggle(wrapper).trigger('click');
            await item(wrapper).trigger('click');

            await typePassword('wrong');
            confirmButton().click();
            await flushPromises();

            expect(leave).not.toHaveBeenCalled();
            expect(confirm().querySelector('[role="alert"]').textContent).toBe('The password is incorrect.');
            expect(confirm().querySelector('input[name="password"]').value).toBe('');
        });

        it('cancels without writing', async () => {
            const writes = mockDelete();
            const wrapper = mountMenu();
            await toggle(wrapper).trigger('click');
            await item(wrapper).trigger('click');

            [...confirm().querySelectorAll('button')].find((b) => b.textContent === 'Cancel').click();
            await flushPromises();

            expect(confirm()).toBeNull();
            expect(writes).toEqual([]);
        });

        it('stays signed in and says why when it is refused', async () => {
            mockDelete({ ok: false, status: 422, body: { errors: { user: ['The last admin cannot be deleted.'] } } });
            const wrapper = mountMenu({}, { ...user, is_admin: true });
            await toggle(wrapper).trigger('click');
            await item(wrapper).trigger('click');

            await typePassword('secret');
            confirmButton().click();
            await flushPromises();

            expect(leave).not.toHaveBeenCalled();
            expect(panel(wrapper).find('[role="alert"]').text()).toBe('The last admin cannot be deleted.');
        });
    });

    it('switches the viewer between light and dark, saved on their account', async () => {
        document.cookie = 'XSRF-TOKEN=test-token';
        global.fetch = vi.fn(async (url, opts = {}) => (url.includes('/sanctum/csrf-cookie')
            ? { ok: true, status: 204, json: async () => null }
            : { ok: true, status: 200, json: async () => ({ ...user, colour_mode: JSON.parse(opts.body).colour_mode }) }));
        const wrapper = mountMenu({}, { ...user, colour_mode: 'light' });
        await toggle(wrapper).trigger('click');

        const item = wrapper.get('[data-colour-mode-toggle]');
        expect(item.attributes('role')).toBe('menuitemcheckbox');
        expect(item.attributes('aria-checked')).toBe('false');
        expect(item.text()).toBe('Dark mode');

        await item.trigger('click');
        await flushPromises();

        const put = global.fetch.mock.calls.find(([, opts]) => opts?.method === 'PUT');
        expect(put[0]).toBe('/api/colour-mode');
        expect(JSON.parse(put[1].body)).toEqual({ colour_mode: 'dark' });
        expect(useAuthStore().user.colour_mode).toBe('dark');
        expect(wrapper.get('[data-colour-mode-toggle]').attributes('aria-checked')).toBe('true');
    });

    it('offers a choice between the original and Memrego 2027, saved on the account', async () => {
        document.cookie = 'XSRF-TOKEN=test-token';
        global.fetch = vi.fn(async (url, opts = {}) => (url.includes('/sanctum/csrf-cookie')
            ? { ok: true, status: 204, json: async () => null }
            : { ok: true, status: 200, json: async () => ({ ...user, theme: JSON.parse(opts.body).theme }) }));
        const wrapper = mountMenu({}, { ...user, theme: 'original' });
        await toggle(wrapper).trigger('click');

        const items = wrapper.findAll('[data-theme-choice]');
        expect(items.map((item) => item.text())).toEqual(['Original', 'Memrego 2027']);
        expect(items.map((item) => item.attributes('role'))).toEqual(['menuitemradio', 'menuitemradio']);
        expect(items.map((item) => item.attributes('aria-checked'))).toEqual(['true', 'false']);

        await items[1].trigger('click');
        await flushPromises();

        const put = global.fetch.mock.calls.find(([, opts]) => opts?.method === 'PUT');
        expect(put[0]).toBe('/api/theme');
        expect(JSON.parse(put[1].body)).toEqual({ theme: '2027' });
        expect(useAuthStore().user.theme).toBe('2027');
        expect(wrapper.findAll('[data-theme-choice]').map((item) => item.attributes('aria-checked'))).toEqual(['false', 'true']);
    });

    it('draws dark mode as a toggle and the themes as a radio group', async () => {
        const wrapper = mountMenu({}, { ...user, theme: 'original' });
        await toggle(wrapper).trigger('click');

        expect(wrapper.get('[data-colour-mode-toggle]').classes()).toContain('menu__item--toggle');
        const group = wrapper.get('[role="group"]');
        expect(group.classes()).toContain('menu__group');
        const label = wrapper.get(`#${group.attributes('aria-labelledby')}`);
        expect(label.text()).toBe('Theme');
        expect(label.classes()).toContain('menu__label');
        const items = group.findAll('[data-theme-choice]');
        expect(items).toHaveLength(2);
        items.forEach((item) => expect(item.classes()).toContain('menu__item--radio'));
    });

    it('leaves the theme alone when the current one is picked again', async () => {
        global.fetch = vi.fn();
        const wrapper = mountMenu({}, { ...user, theme: '2027' });
        await toggle(wrapper).trigger('click');

        await wrapper.findAll('[data-theme-choice]')[1].trigger('click');
        await flushPromises();

        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('says so when the theme could not be switched', async () => {
        document.cookie = 'XSRF-TOKEN=test-token';
        global.fetch = vi.fn(async (url) => (url.includes('/sanctum/csrf-cookie')
            ? { ok: true, status: 204, json: async () => null }
            : { ok: false, status: 500, json: async () => ({ message: 'Server Error' }) }));
        const wrapper = mountMenu({}, { ...user, theme: 'original' });
        await toggle(wrapper).trigger('click');

        await wrapper.findAll('[data-theme-choice]')[1].trigger('click');
        await flushPromises();

        expect(panel(wrapper).find('[role="alert"]').text()).toBe('Could not switch the theme. Please try again.');
        expect(useAuthStore().user.theme).toBe('original');
    });
});

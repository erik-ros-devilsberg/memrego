import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import ProjectSwitcher from '../ProjectSwitcher.vue';
import { useProjectsStore } from '../../stores/projects.js';

// Mock the router so we can assert where a pick navigates.
const { pushMock } = vi.hoisted(() => ({ pushMock: vi.fn() }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push: pushMock }) }));

function seed() {
    const store = useProjectsStore();
    store.apply({ id: 1, slug: 'kopplr-werkt', name: 'Kopplr Werkt' });
    store.apply({ id: 2, slug: 'devilsberg-os', name: 'DevilsbergOS' });
    store.apply({ id: 3, slug: 'dcree', name: 'dcree' });
    return store;
}

let wrapper;

// Attached to the document so focus and outside clicks behave as in a browser.
async function mountSwitcher(props = {}) {
    wrapper = mount(ProjectSwitcher, {
        props: { currentSlug: 'kopplr-werkt', canAdd: false, ...props },
        attachTo: document.body,
    });
    return wrapper;
}

const toggle = () => wrapper.find('button[aria-haspopup="menu"]');
const items = () => wrapper.findAll('[role="menuitem"]');
// What each item leads to: a project's slug, or the item's action.
const entry = (el) => el.getAttribute('data-project') ?? el.getAttribute('data-action');
const entries = () => items().map((i) => entry(i.element));

async function open() {
    await toggle().trigger('click');
    await nextTick();
}

describe('ProjectSwitcher.vue', () => {
    beforeEach(() => { pushMock.mockClear(); seed(); });
    afterEach(() => { wrapper?.unmount(); vi.restoreAllMocks(); });

    it('reflects the open state in aria-expanded', async () => {
        await mountSwitcher();
        expect(toggle().attributes('aria-expanded')).toBe('false');
        expect(wrapper.find('[role="menu"]').exists()).toBe(false);

        await open();
        expect(toggle().attributes('aria-expanded')).toBe('true');
        expect(wrapper.find('[role="menu"]').exists()).toBe(true);

        await toggle().trigger('click');
        expect(toggle().attributes('aria-expanded')).toBe('false');
    });

    it('lists the Overview, then the store projects sorted by name, and marks the current one', async () => {
        await mountSwitcher();
        await open();

        expect(entries()).toEqual(['overview', 'dcree', 'devilsberg-os', 'kopplr-werkt']);
        const current = items().filter((i) => i.attributes('aria-current') === 'true');
        expect(current.map((i) => i.text())).toEqual(['Kopplr Werkt']);
    });

    it('leaves archived projects out of the menu', async () => {
        useProjectsStore().apply({ id: 4, slug: 'old', name: 'Old', status: 'archived' });
        await mountSwitcher();
        await open();

        expect(entries()).not.toContain('old');
    });

    it('navigates to the chosen project dashboard and closes', async () => {
        await mountSwitcher();
        await open();

        await items().find((i) => i.text() === 'dcree').trigger('click');

        expect(pushMock).toHaveBeenCalledWith('/projects/dcree');
        expect(toggle().attributes('aria-expanded')).toBe('false');
    });

    it('navigates to the Overview and closes', async () => {
        await mountSwitcher();
        await open();

        await items()[0].trigger('click');

        expect(pushMock).toHaveBeenCalledWith('/');
        expect(toggle().attributes('aria-expanded')).toBe('false');
    });

    it('names the current project on its button, or the Overview off-project', async () => {
        await mountSwitcher();
        expect(toggle().text()).toBe('Kopplr Werkt');
        expect(toggle().attributes('aria-label')).toContain('Kopplr Werkt');
        wrapper.unmount();

        await mountSwitcher({ currentSlug: null });
        expect(toggle().text()).toBe('Overview');
    });

    it('marks the Overview as current off-project', async () => {
        await mountSwitcher({ currentSlug: null });
        await open();

        const current = items().filter((i) => i.attributes('aria-current') === 'true');
        expect(current.map((i) => entry(i.element))).toEqual(['overview']);
    });

    it('closes on Escape and returns focus to the button', async () => {
        await mountSwitcher();
        await open();

        await wrapper.find('[role="menu"]').trigger('keydown', { key: 'Escape' });

        expect(toggle().attributes('aria-expanded')).toBe('false');
        expect(document.activeElement).toBe(toggle().element);
    });

    it('closes on a click outside, but not on a click inside', async () => {
        await mountSwitcher();
        await open();

        wrapper.find('[role="menu"]').element.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        await nextTick();
        expect(toggle().attributes('aria-expanded')).toBe('true');

        document.body.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        await nextTick();
        expect(toggle().attributes('aria-expanded')).toBe('false');
    });

    it('moves focus with the arrow keys, wrapping at both ends', async () => {
        await mountSwitcher({ currentSlug: null });
        await open();
        const menu = wrapper.find('[role="menu"]');
        const focused = () => entry(document.activeElement);

        // Off-project, opening focuses the Overview.
        expect(focused()).toBe('overview');

        await menu.trigger('keydown', { key: 'ArrowDown' });
        expect(focused()).toBe('dcree');

        await menu.trigger('keydown', { key: 'ArrowDown' });
        await menu.trigger('keydown', { key: 'ArrowDown' });
        await menu.trigger('keydown', { key: 'ArrowDown' });
        expect(focused()).toBe('overview'); // wrapped past the end

        await menu.trigger('keydown', { key: 'ArrowUp' });
        expect(focused()).toBe('kopplr-werkt'); // wrapped past the start
    });

    it('opens with focus on the current project', async () => {
        await mountSwitcher({ currentSlug: 'devilsberg-os' });
        await open();

        expect(entry(document.activeElement)).toBe('devilsberg-os');
    });

    it('offers "+ Add project" to admins only, and asks for it by event', async () => {
        await mountSwitcher({ canAdd: false });
        await open();
        expect(entries()).not.toContain('add-project');
        wrapper.unmount();

        await mountSwitcher({ canAdd: true });
        await open();
        expect(entries().at(-1)).toBe('add-project');

        await items().at(-1).trigger('click');
        expect(wrapper.emitted('add')).toHaveLength(1);
        expect(toggle().attributes('aria-expanded')).toBe('false');
    });

    it('shows a project added to the store while the panel is open', async () => {
        const store = useProjectsStore();
        await mountSwitcher();
        await open();

        store.apply({ id: 9, slug: 'aaa-new', name: 'AAA New' });
        await nextTick();

        expect(entries()[1]).toBe('aaa-new');
    });
});

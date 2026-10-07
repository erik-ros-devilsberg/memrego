import { describe, it, expect, afterEach, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import AppHeader from '../AppHeader.vue';

vi.mock('vue-router', () => ({
    useRoute: () => ({ params: {} }),
    useRouter: () => ({ push: vi.fn() }),
}));

// A switcher stub that asks to add a project, and a modal stub that reports a
// created project, so the header's wiring is tested without their internals.
const ProjectSwitcherStub = {
    name: 'ProjectSwitcher',
    props: ['canAdd'],
    emits: ['add'],
    template: '<button class="switcher-stub" @click="$emit(\'add\')" />',
};
const AccountMenuStub = {
    name: 'AccountMenu',
    props: ['role'],
    template: '<div class="account-stub" />',
};
const ProjectModalStub = {
    name: 'ProjectModal',
    emits: ['created', 'close'],
    template: '<button class="modal-stub" @click="$emit(\'created\', { id: 9 }); $emit(\'close\')" />',
};

function mountHeader(user = { name: 'Erik', is_admin: true }, props = {}) {
    return mount(AppHeader, {
        props,
        global: {
            provide: { user },
            stubs: {
                'router-link': { props: ['to'], template: '<a :href="to"><slot /></a>' },
                ProjectSwitcher: ProjectSwitcherStub,
                ProjectModal: ProjectModalStub,
                AccountMenu: AccountMenuStub,
            },
        },
    });
}

describe('AppHeader.vue', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    it('puts the signed-in user behind the account menu, with no bare Log out button', () => {
        const wrapper = mountHeader();

        expect(wrapper.findComponent(AccountMenuStub).exists()).toBe(true);
        expect(wrapper.findAll('button').some((b) => b.text() === 'Log out')).toBe(false);
    });

    it('hands the role on the current project to the account menu', () => {
        const inProject = mountHeader(undefined, { role: 'stakeholder' });
        expect(inProject.findComponent(AccountMenuStub).props('role')).toBe('stakeholder');

        const outside = mountHeader();
        expect(outside.findComponent(AccountMenuStub).props('role')).toBeNull();
    });

    it('opens the create modal when the switcher asks to add, and closes it after', async () => {
        const wrapper = mountHeader();
        expect(wrapper.find('.modal-stub').exists()).toBe(false);

        await wrapper.find('.switcher-stub').trigger('click');
        expect(wrapper.find('.modal-stub').exists()).toBe(true);

        await wrapper.find('.modal-stub').trigger('click');
        expect(wrapper.find('.modal-stub').exists()).toBe(false);
    });

    it('lets only admins add projects', () => {
        const admin = mountHeader({ name: 'Erik', is_admin: true });
        expect(admin.findComponent(ProjectSwitcherStub).props('canAdd')).toBe(true);

        const member = mountHeader({ name: 'Erik', is_admin: false });
        expect(member.findComponent(ProjectSwitcherStub).props('canAdd')).toBe(false);
    });
});

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SprintDetail from '../SprintDetail.vue';

// Closing a sprint moves to the sprints overview; record where it goes.
const { pushMock } = vi.hoisted(() => ({ pushMock: vi.fn() }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push: pushMock }) }));

const routerLinkStub = {
    'router-link': {
        props: ['to'],
        template: '<a :href="to"><slot /></a>',
    },
};

const OWNER = { update: true, approve: true, close: true, cancel: true };
const DEVELOPER = { update: true, approve: false, close: false, cancel: true };
const STAKEHOLDER = { update: false, approve: false, close: false, cancel: false };

function sprint(overrides = {}) {
    return {
        id: 1,
        slug: '01-first-sprint',
        name: 'First sprint',
        goal: 'Ship the thing',
        start_date: '2026-10-05',
        end_date: '2026-10-09',
        risks: 'Time is short',
        status: 'proposed',
        definition_of_done: ['Tests pass', 'Docs updated'],
        stories: [
            { id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint', outcome: null },
        ],
        can: OWNER,
        ...overrides,
    };
}

const ok = (data) => ({ ok: true, status: 200, json: async () => ({ data }) });

// Answer the sprint, sprint index and work-package GETs; route the PATCH variants through handlers.
function mockApi({ show, workPackages = [], onPatch, onApprove, onCancel, onClose } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/sprints')) return ok([]);
        if (method === 'GET' && url.endsWith('/work-packages')) return ok(workPackages);
        if (method === 'GET') return ok(show);
        if (method === 'PATCH' && url.endsWith('/approve')) return onApprove(url);
        if (method === 'PATCH' && url.endsWith('/cancel')) return onCancel(url);
        if (method === 'PATCH' && url.endsWith('/close')) return onClose(url, opts.body);
        if (method === 'PATCH') return onPatch(url, opts.body ? JSON.parse(opts.body) : {});
        throw new Error(`unexpected ${method} ${url}`);
    });
}

async function mountPage(show, api = {}) {
    global.fetch = mockApi({ show, ...api });
    const wrapper = mount(SprintDetail, {
        props: { slug: 'kopplr-werkt', sprintSlug: '01-first-sprint' },
        global: { stubs: routerLinkStub },
    });
    await flushPromises();
    return wrapper;
}

const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label);
const labels = (wrapper) => wrapper.findAll('[data-actions] .btn').map((b) => b.text());

describe('SprintDetail.vue', () => {
    beforeEach(() => {
        document.cookie = 'XSRF-TOKEN=test-token';
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-10-07T12:00:00'));
    });
    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    describe('header', () => {
        it('leads with the goal, labelled as the sprint goal', async () => {
            const wrapper = await mountPage(sprint());

            const goal = wrapper.find('[data-goal]');
            expect(goal.find('.section-title').text()).toBe('Sprint goal');
            expect(goal.text()).toContain('Ship the thing');
        });

        it('says a cancelled sprint is cancelled', async () => {
            const wrapper = await mountPage(sprint({ status: 'cancelled' }));

            expect(wrapper.find('[data-title] .badge').text()).toBe('Cancelled');
        });
    });

    describe('side panels', () => {
        it('shows the Definition of Done and the risks', async () => {
            const wrapper = await mountPage(sprint());

            const dod = wrapper.find('[aria-label="Definition of Done"]');
            expect(dod.findAll('li').map((li) => li.text())).toEqual(['Tests pass', 'Docs updated']);
            expect(wrapper.find('[aria-label="Risks"]').text()).toContain('Time is short');
        });

        it('says so when the project has no Definition of Done yet', async () => {
            const wrapper = await mountPage(sprint({ definition_of_done: [] }));

            expect(wrapper.find('[aria-label="Definition of Done"]').text()).toContain('No Definition of Done yet.');
        });
    });

    describe('sprint backlog', () => {
        it('nests the work packages under their story', async () => {
            const wrapper = await mountPage(sprint({ status: 'in_progress' }), {
                workPackages: [{ id: 3, text: 'Build the form', status: 'open', story: { slug: '03-login', title: 'Login flow' }, assignee: null }],
            });

            const story = wrapper.find('[data-story-group]');
            expect(story.find('.row__title').text()).toBe('Login flow');
            await story.find('.row__title').trigger('click');
            expect(wrapper.find('[data-story-group]').text()).toContain('Build the form');
        });

        it('lets work packages move between stories only while the sprint is proposed', async () => {
            const workPackages = [{ id: 3, text: 'Form', status: 'open', story: null, assignee: null, can: { update: true } }];

            const proposed = await mountPage(sprint(), { workPackages });
            expect(proposed.find('[aria-label="Move Form to another story"]').exists()).toBe(true);

            const running = await mountPage(sprint({ status: 'in_progress' }), { workPackages });
            expect(running.find('[aria-label="Move Form to another story"]').exists()).toBe(false);
        });

        it('lets a product owner accept a ready story on a running sprint, and shows it done', async () => {
            const wrapper = await mountPage(sprint({ status: 'in_progress', definition_of_done: [] }), {
                workPackages: [{ id: 3, text: 'Build the form', status: 'done', story: { slug: '03-login', title: 'Login flow' }, assignee: null }],
                onPatch: vi.fn(async () => ok({ slug: '03-login', title: 'Login flow', status: 'done' })),
            });

            await button(wrapper.find('[data-story-group]'), 'Accept').trigger('click');
            await button(wrapper.find('[role="dialog"]'), 'Accept').trigger('click');
            await flushPromises();

            expect(button(wrapper.find('[data-story-group]'), 'Accepted').attributes('disabled')).toBeDefined();
        });

        it('offers no Accept on a proposed sprint or to a developer', async () => {
            const workPackages = [{ id: 3, text: 'Form', status: 'done', story: { slug: '03-login', title: 'Login flow' }, assignee: null }];

            const proposed = await mountPage(sprint(), { workPackages });
            expect(button(proposed.find('[data-story-group]'), 'Accept')).toBeUndefined();

            const developer = await mountPage(sprint({ status: 'in_progress', can: DEVELOPER }), { workPackages });
            expect(button(developer.find('[data-story-group]'), 'Accept')).toBeUndefined();
        });
    });

    describe('actions', () => {
        it('gives each phase one primary action for a product owner', async () => {
            const primary = async (status) => {
                const wrapper = await mountPage(sprint({ status }));
                return wrapper.findAll('[data-actions] .btn--primary').map((b) => b.text());
            };

            expect(await primary('proposed')).toEqual(['Approve plan']);
            expect(await primary('in_progress')).toEqual([]);
            expect(await primary('review')).toEqual(['Sign off']);
            expect(await primary('done')).toEqual([]);
        });

        it('offers each action only in its phase', async () => {
            expect(labels(await mountPage(sprint({ status: 'proposed' })))).toEqual(['Approve plan', 'Cancel sprint']);
            expect(labels(await mountPage(sprint({ status: 'in_progress' })))).toEqual(['Sign off', 'Cancel sprint']);
            expect(labels(await mountPage(sprint({ status: 'review' })))).toEqual(['Sign off', 'Send back']);
            expect(labels(await mountPage(sprint({ status: 'done' })))).toEqual([]);
        });

        it('follows the viewer\'s rights', async () => {
            expect(labels(await mountPage(sprint({ status: 'proposed', can: DEVELOPER })))).toEqual(['Cancel sprint']);
            expect(labels(await mountPage(sprint({ status: 'review', can: DEVELOPER })))).toEqual(['Send back']);
            expect(labels(await mountPage(sprint({ status: 'proposed', can: STAKEHOLDER })))).toEqual([]);
        });

        it('approves the plan, which starts the sprint, without reload', async () => {
            const onApprove = vi.fn(async () => ok(sprint({ status: 'in_progress' })));
            const wrapper = await mountPage(sprint(), { onApprove });

            await button(wrapper, 'Approve plan').trigger('click');
            await flushPromises();

            expect(onApprove).toHaveBeenCalled();
            expect(wrapper.find('[data-title] .badge').text()).toBe('Running');
        });

        it('cancels only after confirmation', async () => {
            const onCancel = vi.fn(async () => ok(sprint({ status: 'cancelled' })));
            const wrapper = await mountPage(sprint(), { onCancel });

            await button(wrapper, 'Cancel sprint').trigger('click');
            expect(onCancel).not.toHaveBeenCalled();
            await button(wrapper.find('[role="alertdialog"]'), 'Yes, cancel it').trigger('click');
            await flushPromises();

            expect(onCancel).toHaveBeenCalled();
        });

        it('sends a sprint ready for review back to running', async () => {
            const onPatch = vi.fn(async () => ok(sprint({ status: 'in_progress' })));
            const wrapper = await mountPage(sprint({ status: 'review' }), { onPatch });

            await button(wrapper, 'Send back').trigger('click');
            await flushPromises();

            expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint', { status: 'in_progress' });
        });
    });

    describe('edit in place', () => {
        const editButtons = (wrapper) => wrapper.findAll('button[aria-label^="Edit "]').map((b) => b.attributes('aria-label'));
        const edit = (wrapper, field) => wrapper.get(`button[aria-label="Edit ${field}"]`).trigger('click');

        it('gives the header one pen for name and dates, and the goal and risks their own; no edit modal', async () => {
            const wrapper = await mountPage(sprint());

            expect(editButtons(wrapper)).toEqual(['Edit name and dates', 'Edit goal', 'Edit risks']);
            expect(wrapper.find('[aria-label="Edit sprint"]').exists()).toBe(false);
        });

        it('shows the dates before the status pill', async () => {
            const wrapper = await mountPage(sprint());
            const title = wrapper.get('[data-title]').html();

            expect(title.indexOf('5 Oct')).toBeLessThan(title.indexOf('class="badge"'));
        });

        it('once the sprint runs: the goal pen disabled, saying why; the header pen saves only the name', async () => {
            const onPatch = vi.fn(async (url, body) => ok(sprint({ status: 'in_progress', ...body })));
            const running = await mountPage(sprint({ status: 'in_progress' }), { onPatch });
            const fixed = 'fixed once the sprint runs';

            expect(editButtons(running)).toEqual(['Edit name and dates', `Edit goal (${fixed})`, 'Edit risks']);
            const goal = running.get(`button[aria-label="Edit goal (${fixed})"]`);
            expect(goal.attributes('disabled')).toBeDefined();
            await goal.trigger('click');
            expect(running.find('textarea[name="goal"]').exists()).toBe(false);

            await edit(running, 'name and dates');
            expect(running.get('input[name="start_date"]').attributes('disabled')).toBeDefined();
            expect(running.get('input[name="end_date"]').attributes('disabled')).toBeDefined();
            await running.get('input[name="name"]').setValue('Renamed');
            await running.get('[data-header] form').trigger('submit');
            await flushPromises();

            expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint', { name: 'Renamed' });
            expect(editButtons(await mountPage(sprint({ can: STAKEHOLDER })))).toEqual([]);
        });

        it('edits the goal where it is shown and saves only the goal', async () => {
            const onPatch = vi.fn(async (url, body) => ok(sprint(body)));
            const wrapper = await mountPage(sprint(), { onPatch });

            await edit(wrapper, 'goal');
            await wrapper.get('[data-goal] textarea[name="goal"]').setValue('A sharper goal');
            await wrapper.get('[data-goal] form').trigger('submit');
            await flushPromises();

            expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint', { goal: 'A sharper goal' });
            expect(wrapper.find('[data-goal] textarea').exists()).toBe(false);
            expect(wrapper.get('[data-goal]').text()).toContain('A sharper goal');
            expect(wrapper.get('[data-actions] [role="status"]').text()).toBe('Saved.');
        });

        it('edits the name and both dates together', async () => {
            const onPatch = vi.fn(async (url, body) => ok(sprint(body)));
            const wrapper = await mountPage(sprint(), { onPatch });

            await edit(wrapper, 'name and dates');
            await wrapper.get('input[name="name"]').setValue('Sharper sprint');
            await wrapper.get('input[name="end_date"]').setValue('2026-10-10');
            await wrapper.get('[data-header] form').trigger('submit');
            await flushPromises();

            expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint', { name: 'Sharper sprint', start_date: '2026-10-05', end_date: '2026-10-10' });
            expect(wrapper.find('[data-header] form').exists()).toBe(false);
        });

        it('edits the risks of a running sprint', async () => {
            const onPatch = vi.fn(async (url, body) => ok(sprint({ status: 'in_progress', ...body })));
            const wrapper = await mountPage(sprint({ status: 'in_progress' }), { onPatch });

            await edit(wrapper, 'risks');
            await wrapper.get('textarea[name="risks"]').setValue('More risk');
            await wrapper.get('textarea[name="risks"]').element.form.dispatchEvent(new Event('submit'));
            await flushPromises();

            expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint', { risks: 'More risk' });
        });

        it('cancels without saving', async () => {
            const onPatch = vi.fn();
            const wrapper = await mountPage(sprint(), { onPatch });

            await edit(wrapper, 'name and dates');
            await wrapper.get('input[name="name"]').setValue('Other');
            await button(wrapper.get('[data-header]'), 'Cancel').trigger('click');

            expect(onPatch).not.toHaveBeenCalled();
            expect(wrapper.get('[data-title] h1').text()).toBe('First sprint');
        });

        it('shows a validation error under the field being edited', async () => {
            const onPatch = vi.fn(async () => ({
                ok: false, status: 422, json: async () => ({ message: 'Invalid', errors: { name: ['The name field is required.'] } }),
            }));
            const wrapper = await mountPage(sprint(), { onPatch });

            await edit(wrapper, 'name and dates');
            await wrapper.get('input[name="name"]').setValue('');
            await wrapper.get('[data-header] form').trigger('submit');
            await flushPromises();

            expect(wrapper.get('[data-header] .field__error').text()).toBe('The name field is required.');
            expect(wrapper.find('input[name="name"]').exists()).toBe(true);
        });
    });

    describe('sign off', () => {
        it('offers Accept on a ready story in the sign-off dialog, and keeps it out of the backlog', async () => {
            const wrapper = await mountPage(sprint({
                status: 'review',
                definition_of_done: [],
                stories: [{ id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint', outcome: null }],
            }), {
                workPackages: [{ id: 3, text: 'Form', status: 'done', story: { slug: '03-login', title: 'Login flow' }, assignee: null }],
            });

            await button(wrapper, 'Sign off').trigger('click');
            await flushPromises();
            const dialog = wrapper.findComponent({ name: 'SprintCloseDialog' });
            expect(button(dialog, 'Accept')).toBeTruthy();

            dialog.vm.$emit('accepted', { slug: '03-login', status: 'done' });
            await flushPromises();
            expect(wrapper.find('[aria-label="Sign off sprint"]').text()).toContain('Every story is accepted.');
        });

        it('lists the stories going back to the backlog and closes with no choices', async () => {
            const onClose = vi.fn(async () => ok(sprint({
                status: 'done',
                closed_by_name: 'Olive Owner',
                closed_at: '2026-10-07T10:00:00Z',
                stories: [
                    { id: 9, slug: '03-login', title: 'Login flow', status: 'backlog', outcome: 'returned' },
                    { id: 8, slug: '02-signup', title: 'Signup', status: 'done', outcome: 'accepted' },
                ],
            })));
            const wrapper = await mountPage(sprint({
                status: 'review',
                stories: [
                    { id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint', outcome: null },
                    { id: 8, slug: '02-signup', title: 'Signup', status: 'done', outcome: null },
                ],
            }), { onClose });

            await button(wrapper, 'Sign off').trigger('click');
            await flushPromises();
            const dialog = wrapper.find('[aria-label="Sign off sprint"]');
            expect(dialog.text()).toContain('go back to the backlog');
            expect(dialog.findAll('li .row__title').map((t) => t.text())).toEqual(['Login flow']);
            expect(dialog.find('select').exists()).toBe(false);

            await button(dialog, 'Sign off').trigger('click');
            await flushPromises();

            expect(onClose).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint/close', undefined);
            expect(wrapper.find('[aria-label="Sign off sprint"]').exists()).toBe(false);
            // Closed: back to the sprints overview.
            expect(pushMock).toHaveBeenCalledWith('/projects/kopplr-werkt/sprints');
        });

        it('closes at once, without a confirmation, when every story is accepted', async () => {
            pushMock.mockClear();
            const onClose = vi.fn(async () => ok(sprint({ status: 'done' })));
            const wrapper = await mountPage(sprint({
                status: 'review',
                stories: [{ id: 8, slug: '02-signup', title: 'Signup', status: 'done', outcome: null }],
            }), { onClose });

            await button(wrapper, 'Sign off').trigger('click');
            await flushPromises();

            expect(wrapper.find('[aria-label="Sign off sprint"]').exists()).toBe(false);
            expect(onClose).toHaveBeenCalled();
            expect(pushMock).toHaveBeenCalledWith('/projects/kopplr-werkt/sprints');
        });

        it('shows a refusal of a direct close by the actions', async () => {
            pushMock.mockClear();
            const onClose = vi.fn(async () => ({ ok: false, status: 403, json: async () => ({ message: 'no' }) }));
            const wrapper = await mountPage(sprint({
                status: 'review',
                stories: [{ id: 8, slug: '02-signup', title: 'Signup', status: 'done', outcome: null }],
            }), { onClose });

            await button(wrapper, 'Sign off').trigger('click');
            await flushPromises();

            expect(wrapper.find('[data-header] [role="alert"]').text()).toBe('Could not sign off the sprint. Please try again.');
            expect(pushMock).not.toHaveBeenCalled();
        });

        it('keeps the dialog open with the refusal', async () => {
            const onClose = vi.fn(async () => ({ ok: false, status: 403, json: async () => ({ message: 'no' }) }));
            const wrapper = await mountPage(sprint({ status: 'review' }), { onClose });

            await button(wrapper, 'Sign off').trigger('click');
            await flushPromises();
            await button(wrapper.find('[aria-label="Sign off sprint"]'), 'Sign off').trigger('click');
            await flushPromises();

            expect(wrapper.find('[aria-label="Sign off sprint"] [role="alert"]').text()).toBe('Could not sign off the sprint. Please try again.');
        });
    });

    describe('done sprint', () => {
        it('shows its increment and the close record', async () => {
            const wrapper = await mountPage(sprint({
                status: 'done',
                closed_by_name: 'Olive Owner',
                closed_at: '2026-10-07T10:00:00Z',
                stories: [
                    { id: 8, slug: '02-signup', title: 'Signup', status: 'done', outcome: 'accepted' },
                    { id: 9, slug: '03-login', title: 'Login flow', status: 'backlog', outcome: 'returned' },
                ],
            }));

            const increment = wrapper.find('[aria-label="Increment"]');
            expect(increment.text()).toContain('Signed off by Olive Owner');
            expect(increment.find('[aria-label="Delivered"]').text()).toContain('Signup');
            expect(increment.find('[aria-label="Delivered"]').text()).not.toContain('Login flow');
            expect(increment.find('[aria-label="Back to the backlog"]').text()).toContain('Login flow');
        });

        it('falls back to story status for a sprint closed before outcomes were recorded', async () => {
            const wrapper = await mountPage(sprint({
                status: 'done',
                stories: [{ id: 8, slug: '02-signup', title: 'Signup', status: 'done', outcome: null }],
            }));

            expect(wrapper.find('[aria-label="Delivered"]').text()).toContain('Signup');
        });

        it('has no increment while running', async () => {
            const running = await mountPage(sprint({ status: 'in_progress' }));
            expect(running.find('[aria-label="Increment"]').exists()).toBe(false);
        });
    });

    it('shows a friendly view when the sprint cannot be loaded', async () => {
        global.fetch = vi.fn(async () => ({ ok: false, status: 404, json: async () => ({ message: 'Not found' }) }));
        const wrapper = mount(SprintDetail, {
            props: { slug: 'kopplr-werkt', sprintSlug: 'nope' },
            global: { stubs: routerLinkStub },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('No access');
    });
});

describe('SprintDetail.vue live updates', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval'] });
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('picks up a change by someone else within ten seconds', async () => {
        const wrapper = await mountPage(sprint());
        global.fetch = mockApi({ show: sprint({ goal: 'A sharper goal' }) });

        vi.advanceTimersByTime(10000);
        await flushPromises();

        expect(wrapper.text()).toContain('A sharper goal');
    });

    it('keeps a half-typed edit while the sprint refreshes', async () => {
        const wrapper = await mountPage(sprint());
        await wrapper.get('button[aria-label="Edit name and dates"]').trigger('click');
        await wrapper.find('input[name="name"]').setValue('Half typ');
        global.fetch = mockApi({ show: sprint({ name: 'Renamed elsewhere' }) });

        vi.advanceTimersByTime(10000);
        await flushPromises();

        expect(wrapper.find('input[name="name"]').element.value).toBe('Half typ');
    });
});

describe('SprintDetail.vue stage', () => {
    afterEach(() => vi.restoreAllMocks());

    it('shows the stage once, in the pill: no stepper, day count or time bar', async () => {
        const wrapper = await mountPage(sprint({ status: 'in_progress', start_date: '2026-09-28', end_date: '2026-10-02' }));

        expect(wrapper.find('[data-title] .badge').text()).toBe('Running');
        expect(wrapper.find('[aria-label="Sprint lifecycle"]').exists()).toBe(false);
        expect(wrapper.text()).not.toMatch(/Day \d+ of|days? over|days? left|Starts in/);
        expect(wrapper.find('[aria-label="Timebox used"]').exists()).toBe(false);
    });
});

describe('SprintDetail.vue goal, Definition of Done and risks', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    async function mountWithProject(projectCan, puts = []) {
        const base = mockApi({ show: sprint() });
        global.fetch = vi.fn(async (url, opts = {}) => {
            if ((opts.method ?? 'GET') === 'PUT' && url.endsWith('/definition-of-done')) {
                const body = JSON.parse(opts.body);
                puts.push(body);
                return { ok: true, status: 200, json: async () => ({ data: { id: 5, slug: 'kopplr-werkt', definition_of_done: body.items } }) };
            }
            return base(url, opts);
        });
        const wrapper = mount(SprintDetail, {
            props: { slug: 'kopplr-werkt', sprintSlug: '01-first-sprint' },
            global: { stubs: routerLinkStub, provide: { project: { value: { slug: 'kopplr-werkt', can: projectCan } } } },
        });
        await flushPromises();
        return wrapper;
    }

    it('sits as three columns between the header and the sprint backlog', async () => {
        const wrapper = await mountPage(sprint());
        const row = wrapper.get('[data-sprint-facts]');

        expect(row.classes()).toContain('columns');
        expect(row.findAll(':scope > .card').map((c) => c.attributes('aria-label'))).toEqual(['Sprint goal', 'Definition of Done', 'Risks']);
        const html = wrapper.html();
        expect(html.indexOf('data-sprint-facts')).toBeLessThan(html.indexOf('data-backlog'));
    });

    it('lets whoever may update the project edit the Definition of Done in place', async () => {
        const puts = [];
        const wrapper = await mountWithProject({ update: true }, puts);
        const dod = () => wrapper.get('[aria-label="Definition of Done"]');

        await dod().get('button[aria-label="Edit Definition of Done"]').trigger('click');
        expect(dod().text()).toContain('every story in this project');
        const inputs = dod().findAll('input[name="dod-item"]');
        expect(inputs.map((i) => i.element.value)).toEqual(['Tests pass', 'Docs updated']);
        await inputs[1].setValue('Docs current');
        await dod().findAll('button').find((b) => b.text() === 'Add item').trigger('click');
        await dod().findAll('input[name="dod-item"]')[2].setValue('Reviewed');
        await dod().get('form').trigger('submit');
        await flushPromises();

        expect(puts).toEqual([{ items: ['Tests pass', 'Docs current', 'Reviewed'] }]);
        expect(dod().findAll('li').map((li) => li.text())).toEqual(['Tests pass', 'Docs current', 'Reviewed']);
        expect(dod().find('form').exists()).toBe(false);
    });

    it('offers no Definition of Done edit to someone who may not update the project', async () => {
        const wrapper = await mountWithProject({ update: false });

        expect(wrapper.find('button[aria-label="Edit Definition of Done"]').exists()).toBe(false);
    });
});

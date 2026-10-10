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
const labels = (wrapper) => wrapper.findAll('.sprint-detail__actions .btn').map((b) => b.text());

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

            const goal = wrapper.find('.sprint-detail__goal');
            expect(goal.find('.project-detail__section-title').text()).toBe('Sprint goal');
            expect(goal.text()).toContain('Ship the thing');
        });

        it('shows the timebox: day of the sprint and days left', async () => {
            const wrapper = await mountPage(sprint({ status: 'in_progress' }));

            const timebox = wrapper.find('.timebox');
            expect(timebox.text()).toContain('Day 3 of 5');
            expect(timebox.text()).toContain('2 days left');
            expect(timebox.find('[role="progressbar"]').attributes('aria-valuenow')).toBe('60');
            expect(timebox.classes()).not.toContain('timebox--over');
        });

        it('flags a running sprint past its end date', async () => {
            const wrapper = await mountPage(sprint({ status: 'in_progress', start_date: '2026-09-28', end_date: '2026-10-02' }));

            const timebox = wrapper.find('.timebox');
            expect(timebox.classes()).toContain('timebox--over');
            expect(timebox.text()).toContain('5 days over');
        });

        it('says when a planned sprint starts', async () => {
            const wrapper = await mountPage(sprint({ start_date: '2026-10-12', end_date: '2026-10-16' }));

            expect(wrapper.find('.timebox').text()).toContain('Starts in 5 days');
        });

        it('marks the current step of the lifecycle', async () => {
            const wrapper = await mountPage(sprint({ status: 'review' }));

            const steps = wrapper.findAll('.stepper__step');
            expect(steps.map((s) => s.text())).toEqual(['Proposed', 'Running', 'Ready for review', 'Done']);
            expect(steps[2].attributes('aria-current')).toBe('step');
            expect(steps[1].classes()).toContain('stepper__step--past');
        });

        it('says a cancelled sprint is off the lifecycle', async () => {
            const wrapper = await mountPage(sprint({ status: 'cancelled' }));

            expect(wrapper.find('[aria-current="step"]').exists()).toBe(false);
            expect(wrapper.find('.sprint-detail__title .badge').text()).toBe('Cancelled');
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

            const story = wrapper.find('.sprint-backlog__story');
            expect(story.find('.sprint-backlog__title').text()).toBe('Login flow');
            await story.find('.sprint-backlog__title').trigger('click');
            expect(wrapper.find('.sprint-backlog__story').text()).toContain('Build the form');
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

            await button(wrapper.find('.sprint-backlog__story'), 'Accept').trigger('click');
            await button(wrapper.find('[role="dialog"]'), 'Accept').trigger('click');
            await flushPromises();

            expect(wrapper.find('.sprint-backlog__story .badge').text()).toBe('Done');
        });

        it('offers no Accept on a proposed sprint or to a developer', async () => {
            const workPackages = [{ id: 3, text: 'Form', status: 'done', story: { slug: '03-login', title: 'Login flow' }, assignee: null }];

            const proposed = await mountPage(sprint(), { workPackages });
            expect(button(proposed.find('.sprint-backlog__story'), 'Accept')).toBeUndefined();

            const developer = await mountPage(sprint({ status: 'in_progress', can: DEVELOPER }), { workPackages });
            expect(button(developer.find('.sprint-backlog__story'), 'Accept')).toBeUndefined();
        });
    });

    describe('actions', () => {
        it('gives each phase one primary action for a product owner', async () => {
            const primary = async (status) => {
                const wrapper = await mountPage(sprint({ status }));
                return wrapper.findAll('.sprint-detail__actions .btn--primary').map((b) => b.text());
            };

            expect(await primary('proposed')).toEqual(['Approve plan']);
            expect(await primary('in_progress')).toEqual([]);
            expect(await primary('review')).toEqual(['Sign off']);
            expect(await primary('done')).toEqual([]);
        });

        it('offers each action only in its phase', async () => {
            expect(labels(await mountPage(sprint({ status: 'proposed' })))).toEqual(['Approve plan', 'Edit', 'Cancel sprint']);
            expect(labels(await mountPage(sprint({ status: 'in_progress' })))).toEqual(['Sign off', 'Edit', 'Cancel sprint']);
            expect(labels(await mountPage(sprint({ status: 'review' })))).toEqual(['Sign off', 'Send back', 'Edit']);
            expect(labels(await mountPage(sprint({ status: 'done' })))).toEqual(['Edit']);
        });

        it('follows the viewer\'s rights', async () => {
            expect(labels(await mountPage(sprint({ status: 'proposed', can: DEVELOPER })))).toEqual(['Edit', 'Cancel sprint']);
            expect(labels(await mountPage(sprint({ status: 'review', can: DEVELOPER })))).toEqual(['Send back', 'Edit']);
            expect(labels(await mountPage(sprint({ status: 'proposed', can: STAKEHOLDER })))).toEqual([]);
        });

        it('approves the plan, which starts the sprint, without reload', async () => {
            const onApprove = vi.fn(async () => ok(sprint({ status: 'in_progress' })));
            const wrapper = await mountPage(sprint(), { onApprove });

            await button(wrapper, 'Approve plan').trigger('click');
            await flushPromises();

            expect(onApprove).toHaveBeenCalled();
            expect(wrapper.find('.sprint-detail__title .badge').text()).toBe('Running');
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

    describe('edit', () => {
        it('edits name, goal, dates and risks of a proposed sprint, without criteria', async () => {
            const onPatch = vi.fn(async (url, body) => ok(sprint(body)));
            const wrapper = await mountPage(sprint(), { onPatch });

            await button(wrapper, 'Edit').trigger('click');
            expect(wrapper.find('.checklist').exists()).toBe(false);
            await wrapper.find('textarea[name="goal"]').setValue('A sharper goal');
            await wrapper.find('input[name="end_date"]').setValue('2026-10-10');
            await wrapper.find('form').trigger('submit');
            await flushPromises();

            expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint', {
                name: 'First sprint', goal: 'A sharper goal', risks: 'Time is short',
                start_date: '2026-10-05', end_date: '2026-10-10',
            });
            expect(wrapper.find('.sprint-detail__goal').text()).toContain('A sharper goal');
            expect(wrapper.find('.sprint-detail__actions [role="status"]').text()).toBe('Saved.');
        });

        it('locks the goal and dates of a started sprint and leaves them out of the save', async () => {
            const onPatch = vi.fn(async (url, body) => ok(sprint({ status: 'in_progress', ...body })));
            const wrapper = await mountPage(sprint({ status: 'in_progress' }), { onPatch });

            await button(wrapper, 'Edit').trigger('click');
            expect(wrapper.find('textarea[name="goal"]').attributes('disabled')).toBeDefined();
            expect(wrapper.find('input[name="start_date"]').attributes('disabled')).toBeDefined();
            expect(wrapper.find('input[name="end_date"]').attributes('disabled')).toBeDefined();
            expect(wrapper.text()).toContain('fixed once the plan is approved');

            await wrapper.find('textarea[name="risks"]').setValue('More risk');
            await wrapper.find('form').trigger('submit');
            await flushPromises();

            expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint', {
                name: 'First sprint', risks: 'More risk',
            });
        });

        it('leaves the dates out of the save while an old sprint has none', async () => {
            const onPatch = vi.fn(async (url, body) => ok(sprint({ start_date: null, end_date: null, ...body })));
            const wrapper = await mountPage(sprint({ start_date: null, end_date: null }), { onPatch });

            await button(wrapper, 'Edit').trigger('click');
            await wrapper.find('form').trigger('submit');
            await flushPromises();

            expect(onPatch.mock.calls[0][1]).not.toHaveProperty('start_date');
            expect(onPatch.mock.calls[0][1]).not.toHaveProperty('end_date');
        });

        it('shows inline validation errors on a 422', async () => {
            const onPatch = vi.fn(async () => ({
                ok: false, status: 422, json: async () => ({ message: 'Invalid', errors: { name: ['The name field is required.'] } }),
            }));
            const wrapper = await mountPage(sprint(), { onPatch });

            await button(wrapper, 'Edit').trigger('click');
            await wrapper.find('form').trigger('submit');
            await flushPromises();

            expect(wrapper.find('[role="dialog"]').text()).toContain('The name field is required.');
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

            expect(wrapper.find('.sprint-detail__header [role="alert"]').text()).toBe('Could not sign off the sprint. Please try again.');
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

        it('has no timebox countdown and no increment while running', async () => {
            const done = await mountPage(sprint({ status: 'done' }));
            expect(done.find('.timebox').text()).not.toContain('left');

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
        await button(wrapper, 'Edit').trigger('click');
        await wrapper.find('input[name="name"]').setValue('Half typ');
        global.fetch = mockApi({ show: sprint({ name: 'Renamed elsewhere' }) });

        vi.advanceTimersByTime(10000);
        await flushPromises();

        expect(wrapper.find('[aria-label="Edit sprint"]').exists()).toBe(true);
        expect(wrapper.find('input[name="name"]').element.value).toBe('Half typ');
    });
});

describe('SprintDetail.vue running indicator', () => {
    beforeEach(() => vi.useFakeTimers({ toFake: ['Date'], now: new Date('2026-10-07T12:00:00Z') }));
    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('moves the timebox line only while the sprint runs', async () => {
        const running = await mountPage(sprint({ status: 'in_progress' }));
        expect(running.find('.progress--live').exists()).toBe(true);

        const proposed = await mountPage(sprint({ status: 'proposed' }));
        expect(proposed.find('.progress').exists()).toBe(true);
        expect(proposed.find('.progress--live').exists()).toBe(false);
    });
});

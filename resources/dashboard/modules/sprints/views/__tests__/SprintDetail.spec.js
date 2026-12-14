import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { ref } from 'vue';
import SprintDetail from '../SprintDetail.vue';
import { useSprintsStore } from '../../stores/sprints.js';
import { useStoriesStore } from '../../../stories/stores/stories.js';
import { useSubmissionsStore } from '../../../requests/stores/submissions.js';
import { useWorkPackagesStore } from '../../stores/workPackages.js';
import { stopLive } from '../../../../shared/live.js';
import { useLiveEventsStore } from '../../../live/stores/liveEvents.js';
import { startFakeLive } from '../../../../shared/__tests__/liveFake.js';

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

// A sprint as the page shows it: its stories written out, and the project's
// Definition of Done beside it. `reply` turns it into what the API answers.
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
            { id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint' },
        ],
        can: OWNER,
        ...overrides,
    };
}

const ok = (data) => ({ ok: true, status: 200, json: async () => ({ data }) });

// The sprint response: the row names its stories by id, and the stories come
// beside it, complete (the Definition of Done is the project's).
function response({ stories = [], definition_of_done: dod, ...row }) {
    return {
        data: { ...row, stories: stories.map(({ id }) => ({ id })) },
        stories,
        requests: [],
    };
}
const reply = (s) => ({ ok: true, status: 200, json: async () => response(s) });

// What the project layout does on selecting the project: the stores belong to it.
function selectProject() {
    useSprintsStore().project = 'kopplr-werkt';
    useStoriesStore().project = 'kopplr-werkt';
    useSubmissionsStore().project = 'kopplr-werkt';
}

// Answer the sprint, sprint index and work-package GETs; route the PATCH variants through handlers.
function mockApi({ show, workPackages = [], onPatch, onApprove, onUnapprove, onCancel, onClose } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/sprints')) return ok([]);
        // The sprint's work packages, each naming the sprint it is in.
        if (method === 'GET' && url.endsWith('/work-packages')) return ok(workPackages.map((w) => ({ sprint_id: show?.id ?? 1, ...w })));
        if (method === 'GET' && /\/work-packages\/\d+$/.test(url)) {
            const id = Number(url.split('/').pop());
            return { ok: true, status: 200, json: async () => ({ data: { sprint_id: 1, ...workPackages.find((w) => w.id === id) }, sprint: response(show).data }) };
        }
        if (method === 'GET') return reply(show);
        if (method === 'PATCH' && url.endsWith('/approve')) return onApprove(url);
        if (method === 'PATCH' && url.endsWith('/unapprove')) return onUnapprove(url);
        if (method === 'PATCH' && url.endsWith('/cancel')) return onCancel(url, JSON.parse(opts.body));
        if (method === 'PATCH' && url.endsWith('/close')) return onClose(url, opts.body);
        if (method === 'PATCH') return onPatch(url, opts.body ? JSON.parse(opts.body) : {});
        throw new Error(`unexpected ${method} ${url}`);
    });
}

// Each mount is a fresh visit: a new store, so a sprint mounted earlier in the
// same test is not already known.
async function mountPage(show, api = {}) {
    setActivePinia(createPinia());
    selectProject();
    global.fetch = mockApi({ show, ...api });
    const wrapper = mount(SprintDetail, {
        props: { slug: 'kopplr-werkt', sprintSlug: '01-first-sprint' },
        global: { stubs: routerLinkStub, provide: { project: ref({ definition_of_done: show.definition_of_done ?? [] }) } },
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

        it('leads the quiet line under the title with the slug', async () => {
            const wrapper = await mountPage(sprint());
            const line = wrapper.get('[data-sprint-when]');

            expect(line.get('.row__slug').text()).toBe('01-first-sprint');
            expect(line.text()).toMatch(/^01-first-sprint · /);
            expect(wrapper.get('[data-title] h1').text()).toBe('First sprint');
        });

        it('says a cancelled sprint is cancelled, on the quiet line under the title', async () => {
            const wrapper = await mountPage(sprint({ status: 'cancelled' }));

            expect(wrapper.get('[data-sprint-when]').text()).toContain('Cancelled');
            expect(wrapper.find('[data-title] .badge').exists()).toBe(false);
        });

        it('starts with a breadcrumb back to the sprints', async () => {
            const wrapper = await mountPage(sprint());
            const crumb = wrapper.get('nav.breadcrumb');

            expect(crumb.get('a').attributes('href')).toBe('/projects/kopplr-werkt/sprints');
            expect(crumb.get('[aria-current="page"]').text()).toBe('First sprint');
        });

        it('keeps the title bar to the name and its edit button', async () => {
            const wrapper = await mountPage(sprint());
            const bar = wrapper.get('[data-title]');

            expect(bar.classes()).toContain('page-bar--title');
            expect(bar.findAll(':scope > *').map((el) => el.element.tagName)).toEqual(['H1', 'BUTTON']);
            expect(bar.get('button').classes()).toContain('page-bar__end');
        });
    });

    describe('tabs', () => {
        const tabs = (wrapper) => wrapper.findAll('[data-sprint-bar] [role="tab"]');

        it('opens on the Sprint backlog tab, with Details second', async () => {
            const wrapper = await mountPage(sprint());

            expect(tabs(wrapper).map((t) => t.text())).toEqual(['Sprint backlog', 'Details']);
            expect(tabs(wrapper)[0].attributes('aria-selected')).toBe('true');
            expect(wrapper.get('[data-backlog-tab]').isVisible()).toBe(true);
            expect(wrapper.get('[data-sprint-facts]').isVisible()).toBe(false);
        });

        it('shows the goal and risks under Details', async () => {
            const wrapper = await mountPage(sprint());

            await tabs(wrapper)[1].trigger('click');

            expect(tabs(wrapper)[1].attributes('aria-selected')).toBe('true');
            expect(wrapper.get('[data-sprint-facts]').isVisible()).toBe(true);
            expect(wrapper.get('[data-backlog-tab]').isVisible()).toBe(false);
        });

        it('remembers the chosen tab for the session', async () => {
            const first = await mountPage(sprint());
            await tabs(first)[1].trigger('click');
            first.unmount();

            const again = await mountPage(sprint());

            expect(tabs(again)[1].attributes('aria-selected')).toBe('true');
            expect(again.get('[data-sprint-facts]').isVisible()).toBe(true);
        });

        it('keeps the sprint\'s actions in the tab bar, beside the tabs', async () => {
            const wrapper = await mountPage(sprint());

            expect(wrapper.get('[data-sprint-bar]').classes()).toContain('page-bar--tabs');
            expect(wrapper.find('[data-sprint-bar] [data-actions]').exists()).toBe(true);
        });
    });

    describe('details', () => {
        it('shows the risks, and no Definition of Done: that is edited in Settings', async () => {
            const wrapper = await mountPage(sprint());

            expect(wrapper.find('[aria-label="Risks"]').text()).toContain('Time is short');
            expect(wrapper.find('[aria-label="Definition of Done"]').exists()).toBe(false);
            expect(wrapper.find('button[aria-label="Edit Definition of Done"]').exists()).toBe(false);
        });
    });

    describe('sprint backlog', () => {
        it('nests the work packages under their story', async () => {
            const wrapper = await mountPage(sprint({ status: 'in_progress' }), {
                workPackages: [{ id: 3, title: 'Build the form', status: 'open', story: { slug: '03-login', title: 'Login flow' }, assignee: null }],
            });

            const story = wrapper.find('[data-story-group]');
            expect(story.find('[data-story-head]').text()).toContain('Login flow');
            await story.find('[data-story-head]').trigger('click');
            expect(wrapper.find('[data-story-group]').text()).toContain('Build the form');
        });

        it('lets work packages move between stories only while the sprint is proposed', async () => {
            const workPackages = [{ id: 3, title: 'Form', status: 'open', story: null, assignee: null, can: { update: true } }];

            const proposed = await mountPage(sprint(), { workPackages });
            expect(proposed.find('[aria-label="Move Form to another story"]').exists()).toBe(true);

            const running = await mountPage(sprint({ status: 'in_progress' }), { workPackages });
            expect(running.find('[aria-label="Move Form to another story"]').exists()).toBe(false);
        });

        it('lets a product owner accept a ready story on a running sprint, and shows it done', async () => {
            const wrapper = await mountPage(sprint({ status: 'in_progress', definition_of_done: [] }), {
                workPackages: [{ id: 3, title: 'Build the form', status: 'done', story: { slug: '03-login', title: 'Login flow' }, assignee: null }],
                onPatch: vi.fn(async () => ok({ id: 9, slug: '03-login', title: 'Login flow', status: 'done' })),
            });

            await button(wrapper.find('[data-story-group]'), 'Accept').trigger('click');
            await button(wrapper.find('[role="dialog"]'), 'Accept').trigger('click');
            await flushPromises();

            expect(button(wrapper.find('[data-story-group]'), 'Accepted').attributes('disabled')).toBeDefined();
        });

        it('offers no Accept on a proposed sprint or to a developer', async () => {
            const workPackages = [{ id: 3, title: 'Form', status: 'done', story: { slug: '03-login', title: 'Login flow' }, assignee: null }];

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
            expect(labels(await mountPage(sprint({ status: 'in_progress' })))).toEqual(['Sign off', 'Take back approval', 'Cancel sprint']);
            expect(labels(await mountPage(sprint({ status: 'review' })))).toEqual(['Sign off', 'Send back']);
            expect(labels(await mountPage(sprint({ status: 'done' })))).toEqual([]);
        });

        it('follows the viewer\'s rights', async () => {
            expect(labels(await mountPage(sprint({ status: 'proposed', can: DEVELOPER })))).toEqual(['Cancel sprint']);
            expect(labels(await mountPage(sprint({ status: 'review', can: DEVELOPER })))).toEqual(['Send back']);
            expect(labels(await mountPage(sprint({ status: 'proposed', can: STAKEHOLDER })))).toEqual([]);
        });

        it('approves the plan, which starts the sprint, without reload', async () => {
            const onApprove = vi.fn(async () => reply(sprint({ status: 'in_progress' })));
            const wrapper = await mountPage(sprint(), { onApprove });

            await button(wrapper, 'Approve plan').trigger('click');
            await flushPromises();

            expect(onApprove).toHaveBeenCalled();
            expect(wrapper.get('[data-sprint-when]').text()).toMatch(/· Running$/);
        });

        it('takes back an approval only after confirmation, proposing the sprint again', async () => {
            const onUnapprove = vi.fn(async () => reply(sprint({ status: 'proposed' })));
            const wrapper = await mountPage(sprint({ status: 'in_progress' }), { onUnapprove });

            await button(wrapper, 'Take back approval').trigger('click');
            expect(onUnapprove).not.toHaveBeenCalled();
            await button(wrapper.find('[role="alertdialog"]'), 'Take back').trigger('click');
            await flushPromises();

            expect(onUnapprove).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint/unapprove');
            expect(labels(wrapper)).toEqual(['Approve plan', 'Cancel sprint']);
        });

        it('offers no take back once a story is accepted, nor to a developer', async () => {
            const accepted = sprint({ status: 'in_progress', stories: [{ id: 9, slug: '03-login', title: 'Login flow', status: 'done' }] });

            expect(labels(await mountPage(accepted))).not.toContain('Take back approval');
            expect(labels(await mountPage(sprint({ status: 'in_progress', can: DEVELOPER })))).not.toContain('Take back approval');
        });

        it('cancels only after confirmation', async () => {
            const onCancel = vi.fn(async () => reply(sprint({ status: 'cancelled' })));
            const wrapper = await mountPage(sprint(), { onCancel });

            await button(wrapper, 'Cancel sprint').trigger('click');
            expect(onCancel).not.toHaveBeenCalled();
            await wrapper.find('[role="alertdialog"] input[value="archive"]').setValue();
            await button(wrapper.find('[role="alertdialog"]'), 'Yes, cancel it').trigger('click');
            await flushPromises();

            expect(onCancel).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/01-first-sprint/cancel', { stories: { '03-login': 'archive' } });
        });

        it('sends a sprint ready for review back to running', async () => {
            const onPatch = vi.fn(async () => reply(sprint({ status: 'in_progress' })));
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

        it('shows the slug, the dates, then the status, on the quiet line under the title', async () => {
            const wrapper = await mountPage(sprint());
            const line = wrapper.get('[data-sprint-when]').text();

            expect(line).toMatch(/^01-first-sprint · 5 Oct.*9 Oct · Proposed$/);
        });

        it('once the sprint runs: the goal pen disabled, saying why; the header pen saves only the name', async () => {
            const onPatch = vi.fn(async (url, body) => reply(sprint({ status: 'in_progress', ...body })));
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
            const onPatch = vi.fn(async (url, body) => reply(sprint(body)));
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
            const onPatch = vi.fn(async (url, body) => reply(sprint(body)));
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
            const onPatch = vi.fn(async (url, body) => reply(sprint({ status: 'in_progress', ...body })));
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
                stories: [{ id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint' }],
            }), {
                workPackages: [{ id: 3, title: 'Form', status: 'done', story: { slug: '03-login', title: 'Login flow' }, assignee: null }],
            });

            await button(wrapper, 'Sign off').trigger('click');
            await flushPromises();
            const dialog = wrapper.findComponent({ name: 'SprintCloseDialog' });
            expect(button(dialog, 'Accept')).toBeTruthy();

            // Accepted there: the stories store takes the story, and the dialog follows.
            useStoriesStore().apply({ id: 9, slug: '03-login', title: 'Login flow', status: 'done' });
            await flushPromises();
            expect(wrapper.find('[aria-label="Sign off sprint"]').text()).toContain('Every story is accepted.');
        });

        it('lists the stories going back to the backlog and closes with no choices', async () => {
            const onClose = vi.fn(async () => reply(sprint({
                status: 'done',
                closed_by_name: 'Olive Owner',
                closed_at: '2026-10-07T10:00:00Z',
                // The story sent back has left the sprint.
                stories: [{ id: 8, slug: '02-signup', title: 'Signup', status: 'done' }],
            })));
            const wrapper = await mountPage(sprint({
                status: 'review',
                stories: [
                    { id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint' },
                    { id: 8, slug: '02-signup', title: 'Signup', status: 'done' },
                ],
            }), { onClose });

            await button(wrapper, 'Sign off').trigger('click');
            await flushPromises();
            const dialog = wrapper.find('[aria-label="Sign off sprint"]');
            expect(dialog.text()).toContain('back to the backlog');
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
            const onClose = vi.fn(async () => reply(sprint({ status: 'done' })));
            const wrapper = await mountPage(sprint({
                status: 'review',
                stories: [{ id: 8, slug: '02-signup', title: 'Signup', status: 'done' }],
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
                stories: [{ id: 8, slug: '02-signup', title: 'Signup', status: 'done' }],
            }), { onClose });

            await button(wrapper, 'Sign off').trigger('click');
            await flushPromises();

            expect(wrapper.find('[data-sprint-bar] + [role="alert"]').text()).toBe('Could not sign off the sprint. Please try again.');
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
        it('shows its increment, the stories it kept, and the close record', async () => {
            const wrapper = await mountPage(sprint({
                status: 'done',
                closed_by_name: 'Olive Owner',
                closed_at: '2026-10-07T10:00:00Z',
                stories: [{ id: 8, slug: '02-signup', title: 'Signup', status: 'done' }],
            }));

            const increment = wrapper.find('[aria-label="Increment"]');
            expect(increment.text()).toContain('Signed off by Olive Owner');
            expect(increment.find('[aria-label="Delivered"]').text()).toContain('Signup');
            expect(increment.find('[aria-label="Back to the backlog"]').exists()).toBe(false);
            // Each story shows its slug under its title, as everywhere.
            expect(increment.find('[aria-label="Delivered"] .row__slug').text()).toBe('02-signup');
        });

        it('names a deleted signer as Deleted user', async () => {
            const wrapper = await mountPage(sprint({ status: 'done', closed_by_name: null, closed_at: '2026-10-07T10:00:00Z', stories: [] }));

            expect(wrapper.find('[aria-label="Increment"]').text()).toContain('Signed off by Deleted user');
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
    let live;
    beforeEach(() => {
        document.cookie = 'XSRF-TOKEN=test-token';
        live = startFakeLive();
    });
    afterEach(() => {
        stopLive();
        vi.restoreAllMocks();
    });

    // A notification listing one change: a sprint by slug, a work package under its sprint.
    const change = ({ kind = 'sprint', id = 1, sprint = '01-first-sprint' } = {}) => ({
        project: 'kopplr-werkt',
        messages: ['x'],
        changes: [kind === 'sprint' ? { type: kind, id, slug: sprint, deleted: false } : { type: kind, id, sprint, deleted: false }],
    });

    it('shows a change to the sprint as soon as its store takes it', async () => {
        const wrapper = await mountPage(sprint());
        global.fetch = mockApi({ show: sprint({ goal: 'A sharper goal' }) });

        // The project layout hands the notification to the store (ProjectDetail).
        await useSprintsStore().take('kopplr-werkt', { type: 'sprint', id: 1, slug: '01-first-sprint', deleted: false });
        await flushPromises();

        expect(wrapper.text()).toContain('A sharper goal');
    });

    it('loads its work packages once, and shows a change to one as soon as its store takes it', async () => {
        const wp = { id: 3, position: 1, title: 'Build the form', status: 'open', story: { slug: '03-login', title: 'Login flow' }, assignee: null, updated_at: '2026-10-01T10:00:00.000000Z' };
        const wrapper = await mountPage(sprint({ status: 'in_progress' }), { workPackages: [wp] });
        expect(global.fetch.mock.calls.filter(([url]) => url.endsWith('/sprints/01-first-sprint/work-packages'))).toHaveLength(1);
        global.fetch = mockApi({ show: sprint({ status: 'in_progress' }), workPackages: [{ ...wp, status: 'done', updated_at: '2026-10-05T10:00:00.000000Z' }] });

        // The project layout hands the notification to the store (ProjectDetail).
        await useWorkPackagesStore().take('kopplr-werkt', { type: 'work_package', id: 3, sprint: '01-first-sprint', deleted: false, updated_at: '2026-10-05T10:00:00.000000Z' });
        await flushPromises();

        expect(global.fetch.mock.calls.map(([url]) => url)).toEqual(['/api/projects/kopplr-werkt/sprints/01-first-sprint/work-packages/3']);
        expect(wrapper.find('[data-story-group] .badge').text()).toBe('Ready');
    });

    it('fetches nothing itself on a notification: the stores follow it', async () => {
        await mountPage(sprint());
        global.fetch = mockApi({ show: sprint() });

        live.push(change());
        live.push({ project: 'kopplr-werkt', messages: ['x'], changes: [{ type: 'story', id: 9, slug: '03-login', deleted: false }] });
        live.push(change({ kind: 'work_package', id: 3 }));
        await flushPromises();

        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('keeps a half-typed edit when the sprint changes', async () => {
        const wrapper = await mountPage(sprint());
        await wrapper.get('button[aria-label="Edit name and dates"]').trigger('click');
        await wrapper.find('input[name="name"]').setValue('Half typ');

        useSprintsStore().apply(response(sprint({ name: 'Renamed elsewhere', updated_at: '2026-10-09T10:00:00.000000Z' })).data);
        await flushPromises();

        expect(wrapper.find('input[name="name"]').element.value).toBe('Half typ');
        expect(wrapper.get('[data-title] h1').text()).toBe('Renamed elsewhere');
    });
});

describe('SprintDetail.vue stage', () => {
    afterEach(() => vi.restoreAllMocks());

    it('shows the stage once, in the pill: no stepper, day count or time bar', async () => {
        const wrapper = await mountPage(sprint({ status: 'in_progress', start_date: '2026-09-28', end_date: '2026-10-02' }));

        expect(wrapper.get('[data-sprint-when]').text()).toMatch(/· Running$/);
        expect(wrapper.find('[aria-label="Sprint lifecycle"]').exists()).toBe(false);
        expect(wrapper.text()).not.toMatch(/Day \d+ of|days? over|days? left|Starts in/);
        expect(wrapper.find('[aria-label="Timebox used"]').exists()).toBe(false);
    });
});

describe('SprintDetail.vue goal and risks', () => {
    afterEach(() => vi.restoreAllMocks());

    it('sit on the Details tab as one grey card holding two white boxes', async () => {
        const wrapper = await mountPage(sprint());
        const facts = wrapper.get('[data-sprint-facts]');

        expect(facts.classes()).toContain('card');
        expect(facts.findAll(':scope > .card').map((c) => [c.attributes('aria-label'), c.classes('card--paper')])).toEqual([
            ['Sprint goal', true],
            ['Risks', true],
        ]);
    });
});

describe('SprintDetail.vue loading', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        selectProject();
    });
    afterEach(() => vi.restoreAllMocks());

    const showFetches = () => global.fetch.mock.calls.filter(([url, opts]) => (opts?.method ?? 'GET') === 'GET' && url.endsWith('/sprints/01-first-sprint')).length;
    const mountNow = () => mount(SprintDetail, {
        props: { slug: 'kopplr-werkt', sprintSlug: '01-first-sprint' },
        global: { stubs: routerLinkStub },
    });

    it('shows a sprint from the loaded list at once, and fetches it once when a story is not held yet', async () => {
        global.fetch = mockApi({ show: sprint() });
        useSprintsStore().apply(response(sprint()).data);

        const wrapper = mountNow();

        expect(wrapper.text()).not.toContain('Loading sprint');
        expect(wrapper.text()).toContain('First sprint');
        expect(wrapper.get('[data-backlog-tab]').text()).toContain('Loading the backlog');
        await flushPromises();
        expect(wrapper.get('[data-backlog-tab]').text()).not.toContain('Loading the backlog');
        expect(wrapper.text()).toContain('Login flow');
        expect(showFetches()).toBe(1);
    });

    it('fetches nothing more when the sprint and its stories are held', async () => {
        global.fetch = mockApi({ show: sprint() });
        const held = response(sprint());
        useSprintsStore().apply(held.data);
        held.stories.forEach((row) => useStoriesStore().apply(row));

        const wrapper = mountNow();
        await flushPromises();

        expect(wrapper.text()).toContain('Login flow');
        expect(showFetches()).toBe(0);
    });
});

describe('SprintDetail.vue changed mark', () => {
    afterEach(() => vi.restoreAllMocks());

    it('counts opening the sprint as interacting with it', async () => {
        setActivePinia(createPinia());
        const live = useLiveEventsStore();
        live.receive({ project: 'kopplr-werkt', messages: ['x'], changes: [{ type: 'sprint', id: 1, slug: '01-first-sprint', deleted: false }] });
        global.fetch = mockApi({ show: sprint() });
        mount(SprintDetail, { props: { slug: 'kopplr-werkt', sprintSlug: '01-first-sprint' }, global: { stubs: routerLinkStub } });
        await flushPromises();

        expect(live.isChanged('kopplr-werkt', 'sprint:01-first-sprint')).toBe(false);
    });
});

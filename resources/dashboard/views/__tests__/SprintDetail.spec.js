import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SprintDetail from '../SprintDetail.vue';

const routerLinkStub = {
    'router-link': {
        props: ['to'],
        template: '<a :href="to"><slot /></a>',
    },
};

function sprint(overrides = {}) {
    return {
        id: 1,
        slug: '01-first-sprint',
        name: 'First sprint',
        goal: 'Ship the thing',
        start_date: '2026-09-28',
        end_date: '2026-10-02',
        risks: 'Time',
        status: 'proposed',
        acceptance_criteria: [
            { text: 'Criterion one', done: false },
            { text: 'Criterion two', done: true },
        ],
        stories: [
            { id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint' },
        ],
        ...overrides,
    };
}

// Answer the index and show GETs, and route the PATCH variants (base/approve/cancel/close) through handlers.
function mockApi({ show, index = [], workPackages = [], onPatch, onApprove, onCancel, onClose } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/sprints')) {
            return { ok: true, status: 200, json: async () => ({ data: index }) };
        }
        if (method === 'GET' && url.endsWith('/work-packages')) {
            return { ok: true, status: 200, json: async () => ({ data: workPackages }) };
        }
        if (method === 'GET') {
            return { ok: true, status: 200, json: async () => ({ data: show }) };
        }
        if (method === 'PATCH' && url.endsWith('/approve')) return onApprove(url);
        if (method === 'PATCH' && url.endsWith('/cancel')) return onCancel(url);
        if (method === 'PATCH' && url.endsWith('/close')) return onClose(url, JSON.parse(opts.body ?? '{}'));
        if (method === 'PATCH') return onPatch(url, JSON.parse(opts.body));
        throw new Error(`unexpected ${method} ${url}`);
    });
}

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', sprintSlug: '01-first-sprint', ...props },
    global: { stubs: routerLinkStub },
});

// Locate an action button by its visible label.
const button = (wrapper, label) =>
    wrapper.findAll('button').find((b) => b.text() === label);

// The sprint's fields are edited in a modal, opened from the header.
async function openEdit(wrapper) {
    await button(wrapper, 'Edit').trigger('click');
}

describe('SprintDetail.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('populates fields and the criteria checklist from the loaded sprint', async () => {
        global.fetch = mockApi({ show: sprint() });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();
        await openEdit(wrapper);

        expect(wrapper.find('input[name="name"]').element.value).toBe('First sprint');
        expect(wrapper.find('textarea[name="goal"]').element.value).toBe('Ship the thing');
        expect(wrapper.findAll('.checklist--criteria .checklist__item')).toHaveLength(2);
        // Tasks are their own resource now; the old JSON checklist editor is gone.
        expect(wrapper.find('.checklist--tasks').exists()).toBe(false);
    });

    it('lists the sprint work packages with the sprint stories to link to', async () => {
        global.fetch = mockApi({
            show: sprint(),
            workPackages: [{ id: 3, text: 'Build the form', status: 'open', story: null, assignee: null, can: { update: true } }],
        });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        const row = wrapper.find('.work-package');
        expect(row.text()).toContain('Build the form');
        expect(row.findAll('select[name="story"] option').map((o) => o.element.value)).toEqual(['', '03-login']);
    });

    it('shows the work packages as a board of open, in progress and done columns', async () => {
        global.fetch = mockApi({
            show: sprint(),
            workPackages: [
                { id: 3, text: 'Build the form', status: 'open', story: null, assignee: null },
                { id: 4, text: 'Wire the API', status: 'in_progress', story: null, assignee: { id: 1, name: 'Ada' } },
                { id: 5, text: 'Write docs', status: 'done', story: null, assignee: null },
            ],
        });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        const columns = wrapper.findAll('.board__column');
        expect(columns.map((c) => c.find('.board__title').text())).toEqual(['Open 1', 'In progress 1', 'Done 1']);
        expect(columns[1].text()).toContain('Wire the API');
        expect(columns[1].text()).toContain('Ada');
        expect(columns[2].text()).toContain('Write docs');
    });

    it('keeps the sprint fields out of the page until Edit is chosen', async () => {
        global.fetch = mockApi({ show: sprint() });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(wrapper.find('input[name="name"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Ship the thing');
        await openEdit(wrapper);
        expect(wrapper.find('.modal-overlay input[name="name"]').exists()).toBe(true);
    });

    it('links each story through to its edit view', async () => {
        global.fetch = mockApi({ show: sprint() });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        const link = wrapper.find('.sprint-detail__story-list a');
        expect(link.attributes('href')).toBe('/projects/kopplr-werkt/stories/03-login');
        expect(link.text()).toContain('Login flow');
    });

    it('edits and removes criteria and saves them via PATCH, without tasks', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: sprint(body) }),
        }));
        global.fetch = mockApi({ show: sprint(), onPatch });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();
        await openEdit(wrapper);

        // edit first criterion text
        await wrapper.find('.checklist--criteria .checklist__item .checklist__text').setValue('Edited one');
        // remove the second criterion
        const removes = wrapper.findAll('.checklist--criteria button').filter((b) => b.text() === 'Remove');
        await removes[1].trigger('click');

        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const body = onPatch.mock.calls[0][1];
        expect(body.acceptance_criteria).toHaveLength(1);
        expect(body.acceptance_criteria[0]).toMatchObject({ text: 'Edited one' });
        expect(body).not.toHaveProperty('tasks');
        expect(wrapper.find('[role="status"]').text()).toContain('Saved');
    });

    it('shows the sprint dates and saves a changed end date', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: sprint(body) }),
        }));
        global.fetch = mockApi({ show: sprint(), onPatch });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();
        await openEdit(wrapper);

        expect(wrapper.find('input[name="start_date"]').element.value).toBe('2026-09-28');
        await wrapper.find('input[name="end_date"]').setValue('2026-10-09');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const body = onPatch.mock.calls[0][1];
        expect(body).toMatchObject({ start_date: '2026-09-28', end_date: '2026-10-09' });
    });

    it('leaves the dates out of the save while an old sprint has none', async () => {
        // The API refuses to clear a date, so empty inputs must not be sent as null.
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ start_date: null, end_date: null, ...body }) }),
        }));
        global.fetch = mockApi({ show: sprint({ start_date: null, end_date: null }), onPatch });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();
        await openEdit(wrapper);

        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const body = onPatch.mock.calls[0][1];
        expect(body).not.toHaveProperty('start_date');
        expect(body).not.toHaveProperty('end_date');
    });

    it('accepts a story in the sprint and shows it done without reload', async () => {
        const calls = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (method === 'GET') return { ok: true, status: 200, json: async () => ({ data: sprint() }) };
            calls.push({ url, method });
            return { ok: true, status: 200, json: async () => ({ data: { id: 9, slug: '03-login', title: 'Login flow', status: 'done' } }) };
        });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Accept').trigger('click');
        await flushPromises();

        expect(calls).toContainEqual({ url: '/api/projects/kopplr-werkt/stories/03-login/accept', method: 'PATCH' });
        expect(wrapper.find('.sprint-detail__story-row').text()).toContain('done');
        expect(button(wrapper, 'Accept')).toBeUndefined();
    });

    it('offers Accept only on stories that are in the sprint', async () => {
        global.fetch = mockApi({ show: sprint({ stories: [
            { id: 9, slug: '03-login', title: 'Login flow', status: 'done' },
            { id: 10, slug: '04-logout', title: 'Logout', status: 'shaping' },
        ] }) });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(button(wrapper, 'Accept')).toBeUndefined();
    });

    it('says so when accepting a story is refused', async () => {
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (method === 'GET') return { ok: true, status: 200, json: async () => ({ data: sprint() }) };
            return { ok: false, status: 403, json: async () => ({ message: 'Forbidden' }) };
        });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Accept').trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain('Could not accept the story');
        expect(wrapper.find('.sprint-detail__story-row').text()).toContain('in sprint');
    });

    it('shows inline validation errors on a 422', async () => {
        const onPatch = vi.fn(async () => ({
            ok: false, status: 422,
            json: async () => ({ message: 'bad', errors: { name: ['The name field is required.'] } }),
        }));
        global.fetch = mockApi({ show: sprint(), onPatch });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();
        await openEdit(wrapper);

        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(wrapper.find('.field__error').text()).toContain('required');
    });

    it('approves via PATCH and reflects the new status without reload', async () => {
        const onApprove = vi.fn(async () => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: 'approved' }) }),
        }));
        global.fetch = mockApi({ show: sprint({ status: 'proposed' }), onApprove });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(button(wrapper, 'Approve')).toBeTruthy();
        await button(wrapper, 'Approve').trigger('click');
        await flushPromises();

        expect(onApprove).toHaveBeenCalledOnce();
        // approved sprints no longer offer Approve
        expect(button(wrapper, 'Approve')).toBeFalsy();
    });

    it('cancels only after confirmation', async () => {
        const onCancel = vi.fn(async () => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: 'cancelled' }) }),
        }));
        global.fetch = mockApi({ show: sprint({ status: 'proposed' }), onCancel });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Cancel sprint').trigger('click');
        expect(onCancel).not.toHaveBeenCalled();

        await button(wrapper, 'Yes, cancel it').trigger('click');
        await flushPromises();

        expect(onCancel).toHaveBeenCalledOnce();
        // a cancelled sprint offers neither approve nor cancel
        expect(button(wrapper, 'Approve')).toBeFalsy();
        expect(button(wrapper, 'Cancel sprint')).toBeFalsy();
    });

    it('hides Approve on already-approved sprints but still offers Cancel', async () => {
        global.fetch = mockApi({ show: sprint({ status: 'approved' }) });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(button(wrapper, 'Approve')).toBeFalsy();
        expect(button(wrapper, 'Cancel sprint')).toBeTruthy();
    });

    it('closes a sprint in a modal with an explicit choice per unfinished item', async () => {
        const onClose = vi.fn(async () => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: 'done' }) }),
        }));
        global.fetch = mockApi({
            show: sprint({ status: 'review', stories: [
                { id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint' },
                { id: 10, slug: '04-logout', title: 'Logout', status: 'done' },
            ] }),
            index: [
                { id: 1, slug: '01-first-sprint', name: 'First sprint', status: 'review' },
                { id: 2, slug: 'next', name: 'Next week', status: 'approved' },
                { id: 3, slug: 'old', name: 'Old', status: 'done' },
            ],
            workPackages: [
                { id: 5, text: 'Write tests', status: 'in_progress', story: null, assignee: null },
                { id: 6, text: 'Ship it', status: 'done', story: null, assignee: null },
            ],
            onClose,
        });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        // A sprint in review is waiting to be closed, not for approval.
        expect(button(wrapper, 'Approve')).toBeFalsy();
        await button(wrapper, 'Close sprint').trigger('click');
        await flushPromises();

        const dialog = wrapper.find('.modal-overlay [role="dialog"][aria-label="Close sprint"]');
        expect(dialog.exists()).toBe(true);
        // Only the unfinished story, the open criterion and the open work package need a decision.
        expect(dialog.findAll('select')).toHaveLength(3);

        const story = dialog.find('select[name="story-03-login"]');
        expect(story.findAll('option').map((o) => o.element.value)).toEqual(['', 'accept', 'backlog', 'next']);
        const criterion = dialog.find('select[name="criterion-0"]');
        expect(criterion.findAll('option').map((o) => o.element.value)).toEqual(['', 'met', 'waived', 'next']);
        const workPackage = dialog.find('select[name="work-package-5"]');
        expect(workPackage.findAll('option').map((o) => o.element.value)).toEqual(['', 'done', 'drop', 'next']);

        await story.setValue('accept');
        await criterion.setValue('next');
        await workPackage.setValue('drop');
        await button(wrapper, 'Close sprint (3 decided)').trigger('click');
        await flushPromises();

        expect(onClose).toHaveBeenCalledWith(
            expect.stringMatching(/\/sprints\/01-first-sprint\/close$/),
            { unfinished: { '03-login': 'accept' }, criteria: { 0: 'next' }, work_packages: { 5: 'drop' } },
        );
        expect(wrapper.find('.modal-overlay').exists()).toBe(false);
        expect(wrapper.find('.badge').text()).toBe('done');
        expect(button(wrapper, 'Close sprint')).toBeFalsy();
        expect(button(wrapper, 'Send back')).toBeFalsy();
    });

    it('has no defaults: close stays disabled until every item has a choice', async () => {
        const onClose = vi.fn();
        global.fetch = mockApi({ show: sprint({ status: 'in_progress' }), onClose });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Close sprint').trigger('click');
        await flushPromises();

        const dialog = wrapper.find('[role="dialog"][aria-label="Close sprint"]');
        const confirm = dialog.find('button.btn--primary');
        expect(dialog.find('select[name="story-03-login"]').element.value).toBe('');
        expect(confirm.attributes('disabled')).toBeDefined();

        await dialog.find('select[name="story-03-login"]').setValue('backlog');
        expect(confirm.attributes('disabled')).toBeDefined();
        await dialog.find('select[name="criterion-0"]').setValue('waived');
        expect(confirm.attributes('disabled')).toBeUndefined();
    });

    it('is a plain confirm when nothing is unfinished', async () => {
        const onClose = vi.fn(async () => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: 'done' }) }),
        }));
        global.fetch = mockApi({
            show: sprint({
                status: 'review',
                stories: [{ id: 9, slug: '03-login', title: 'Login flow', status: 'done' }],
                acceptance_criteria: [{ text: 'Met', done: true }],
            }),
            onClose,
        });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Close sprint').trigger('click');
        await flushPromises();

        const dialog = wrapper.find('[role="dialog"][aria-label="Close sprint"]');
        expect(dialog.findAll('select')).toHaveLength(0);
        expect(dialog.text()).toContain('Everything is finished');
        await dialog.find('button.btn--primary').trigger('click');
        await flushPromises();

        expect(onClose.mock.calls[0][1]).toEqual({ unfinished: {}, criteria: {}, work_packages: {} });
    });

    it('does not close until confirmed', async () => {
        const onClose = vi.fn();
        global.fetch = mockApi({ show: sprint({ status: 'approved' }), onClose });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Close sprint').trigger('click');
        await flushPromises();
        await button(wrapper, 'Keep open').trigger('click');

        expect(onClose).not.toHaveBeenCalled();
        expect(wrapper.find('[role="dialog"][aria-label="Close sprint"]').exists()).toBe(false);
    });

    it('sends a sprint in review back to in progress', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: body.status }) }),
        }));
        global.fetch = mockApi({ show: sprint({ status: 'review' }), onPatch });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Send back').trigger('click');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith(expect.stringMatching(/\/sprints\/01-first-sprint$/), { status: 'in_progress' });
        expect(button(wrapper, 'Send back')).toBeFalsy();
    });

    it('offers Close on approved, in progress and review sprints, and Send back only in review', async () => {
        for (const [status, close, sendBack] of [
            ['proposed', false, false], ['approved', true, false], ['in_progress', true, false],
            ['review', true, true], ['done', false, false], ['cancelled', false, false],
        ]) {
            global.fetch = mockApi({ show: sprint({ status }) });
            const wrapper = mount(SprintDetail, mountOpts());
            await flushPromises();

            expect(!!button(wrapper, 'Close sprint'), status).toBe(close);
            expect(!!button(wrapper, 'Send back'), status).toBe(sendBack);
            wrapper.unmount();
        }
    });

    it('says so when closing is refused', async () => {
        const onClose = vi.fn(async () => ({ ok: false, status: 403, json: async () => ({ message: 'no' }) }));
        global.fetch = mockApi({ show: sprint({ status: 'review' }), onClose });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Close sprint').trigger('click');
        await flushPromises();
        const dialog = wrapper.find('[role="dialog"][aria-label="Close sprint"]');
        await dialog.find('select[name="story-03-login"]').setValue('backlog');
        await dialog.find('select[name="criterion-0"]').setValue('met');
        await dialog.find('button.btn--primary').trigger('click');
        await flushPromises();

        // The modal stays open with the refusal, so no choice is lost.
        expect(wrapper.find('.modal-overlay .field__error').text()).toContain('Could not close');
    });
});

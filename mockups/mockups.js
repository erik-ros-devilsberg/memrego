// Mockup behaviour. Each page is the SPA's rendered markup for one screen or
// state; this script adds the shared header (with the live-events proposal),
// the mockup controls, and clicks that move between states. Nothing is saved.
(function () {
    const body = document.body;

    // --- Live events: session-only, kept in sessionStorage so they survive moving
    // between mockup pages (the SPA keeps them in memory for the session) ---
    // [tab, the changed item's row title, text, work package text?]. The title is
    // how the mockup finds the item's row on the list page; a work package change
    // marks its sprint there, and on the sprint page its story's row while the
    // fold is closed, its own row once the fold is open, until that row is
    // interacted with.
    const SPRINT = 'Running sprint: calm and complete';
    const SAMPLE_EVENTS = [
        ['sprints', SPRINT, `Sprint "${SPRINT}" moved to review`],
        ['requests', 'Request 3', 'New request: Request 3'],
        ['stories', 'Stakeholders vote on the backlog', 'Story "Stakeholders vote on the backlog" moved to in sprint'],
        ['sprints', SPRINT, 'Work package "Work package 1.1" done', 'Work package 1.1'],
        ['requests', 'Request 6', 'Request 6 accepted into the backlog'],
        ['sprints', SPRINT, 'Work package "Work package 2.2" moved to in progress', 'Work package 2.2'],
        ['stories', 'A short one', 'New story "A short one"'],
        ['requests', 'Request 9', 'New request: Request 9'],
    ];
    const LIST = { requests: 'requests.html', stories: 'stories.html', sprints: 'sprints.html' };
    const store = {
        get(key, fallback) {
            try { return JSON.parse(sessionStorage.getItem(key)) ?? fallback; } catch { return fallback; }
        },
        set(key, value) {
            try { sessionStorage.setItem(key, JSON.stringify(value)); } catch { /* ignore */ }
        },
    };
    let events = store.get('mock-events-v2', null);
    // Changed items not interacted with yet, as "tab|title", and changed work
    // packages as "wp|text". Each has a tint on its row until it is interacted
    // with; a tab's pill counts its own (work packages count through their
    // sprint) and clears at 0.
    let changed = store.get('mock-changed-v2', null);
    const keysOf = (e) => [`${e.tab}|${e.item}`, ...(e.wp ? [`wp|${e.wp}`] : [])];
    if (!events || !changed) {
        // Seed a short session so the line, the pills and the tints have something to show.
        const now = Date.now();
        events = [SAMPLE_EVENTS[1], SAMPLE_EVENTS[3], SAMPLE_EVENTS[0]].map(([tab, item, text, wp], i) =>
            ({ tab, item, wp, href: LIST[tab], text, at: now - (3 - i) * 240000 }));
        changed = [...new Set(events.flatMap(keysOf))];
    }
    store.set('mock-events-v2', events);
    store.set('mock-changed-v2', changed);
    const rowKey = (row) => {
        const kind = row.matches('[data-request]') ? 'requests' : row.matches('[data-story]') ? 'stories' : 'sprints';
        return `${kind}|${row.querySelector('.row__title')?.textContent.trim()}`;
    };
    const wpKey = (row) => `wp|${row.querySelector('[data-text]')?.textContent.trim()}`;
    const ROWS = '[data-request], [data-story], [data-sprint]';

    // --- Shared header (same markup as AppHeader.vue + ProjectDetail.vue) ---
    const header = document.getElementById('app-header');
    if (header) {
        const project = body.dataset.project !== 'none';
        const projectName = body.dataset.projectName || 'Central Planning';
        header.outerHTML = `
            <header class="app-header">
                <a href="index.html" class="app-header__home" aria-label="Overview">
                    <img class="app-header__logo" src="../public/logo/memrego-logo-256x256.webp" alt="Memrego" height="32">
                </a>
                <div class="project-switcher">
                    <button type="button" class="tabs__tab project-switcher__button" aria-label="Change project (current: ${project ? projectName : 'Overview'})">
                        <span class="project-switcher__name">${project ? projectName : 'Overview'}</span>
                        <svg class="project-switcher__icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9l5-5 5 5"/><path d="M7 15l5 5 5-5"/></svg>
                    </button>
                </div>
                <h1 class="visually-hidden">${project ? projectName : 'Projects'}</h1>
                ${project ? menu(body.dataset.tab) : ''}
                <div class="app-header__user">
                    ${feed()}
                    <div class="account-menu">
                        <button type="button" class="btn account-menu__button" aria-label="Account" data-toggle="account-panel">
                            <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><circle cx="9" cy="6" r="3.2" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M2.5 16c1-3.2 3.5-4.8 6.5-4.8s5.5 1.6 6.5 4.8" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
                        </button>
                        <div class="card menu account-menu__panel" id="account-panel" hidden>
                            <div class="account-menu__who">
                                <div class="account-menu__name">erik.ros</div>
                                <div class="row__meta">erik.ros@devilsberg.com</div>
                                ${project ? '<div class="row__meta">Product owner on this project</div>' : ''}
                            </div>
                            <a class="menu__item menu__item--add" href="login.html">Log out</a>
                        </div>
                    </div>
                </div>
            </header>`;
    }

    function menu(active) {
        const items = [
            ['dashboard', 'Dashboard', 'project.html'],
            ['requests', 'Requests', 'requests.html'],
            ['stories', 'Stories', 'stories.html'],
            ['sprints', 'Sprints', 'sprints.html'],
            ['roadmaps', 'Roadmaps', 'roadmaps.html'],
            ['settings', 'Settings', 'settings.html'],
        ];
        return `<nav class="tabs tabs--header" aria-label="Project">${items.map(([key, label, href]) =>
            `<a class="tabs__tab${key === active ? ' tabs__tab--active' : ''}" href="${href}" data-tab-key="${key}">${label}<span class="badge badge--count" data-count="${key}" hidden></span></a>`).join('')}</nav>`;
    }

    // The event feed: one line (latest event, up/down through earlier ones) when
    // the header has room for it, else only the bell, which flashes once when an
    // event arrives and opens a list of the latest five.
    // Newer/older: the project switcher's chevrons, cut in two.
    function steps(target, newerOff = false, olderOff = false) {
        const half = (dir, box, d, off) => `<button type="button" class="event-feed__step" data-feed="${dir}" data-feed-target="${target}" aria-label="${dir === 'newer' ? 'Newer' : 'Older'} events" title="${dir === 'newer' ? 'Newer' : 'Older'}"${off ? ' disabled' : ''}><svg viewBox="${box}" width="16" height="8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg></button>`;
        return `<span class="event-feed__steps">${half('newer', '0 0 24 12', 'M7 9l5-5 5 5', newerOff)}${half('older', '0 12 24 12', 'M7 15l5 5 5-5', olderOff)}</span>`;
    }

    function feed() {
        const line = (id) => `
            <div class="event-feed__line" ${id ? `id="${id}"` : ''}>
                <a class="event-feed__text" href="#"><span class="event-feed__time"></span> <span class="event-feed__label"></span></a>
                <span class="event-feed__position row__meta"></span>
                ${steps('line')}
            </div>`;
        return `
            <div class="event-feed">
                ${line()}
                <div class="event-feed__compact">
                    <button type="button" class="btn account-menu__button event-feed__bell" aria-label="Events" data-toggle="event-panel">
                        <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><path d="M4.5 12.5V8a4.5 4.5 0 0 1 9 0v4.5l1.2 1.5H3.3zM7.3 15.5a1.8 1.8 0 0 0 3.4 0" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                    </button>
                    <div class="card menu account-menu__panel event-feed__panel" id="event-panel" role="menu" aria-label="Latest events" hidden></div>
                </div>
            </div>`;
    }

    // Which event the line shows, and where the bell's list starts: 0 is the newest.
    let position = 0;
    let listStart = 0;
    function renderFeed() {
        const newestFirst = [...events].reverse();
        const event = newestFirst[position];
        document.querySelectorAll('.event-feed__line').forEach((line) => {
            line.querySelector('.event-feed__text').href = event ? event.href : '#';
            line.querySelector('.event-feed__text').title = event ? event.text : '';
            line.querySelector('.event-feed__time').textContent = event
                ? new Date(event.at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
            line.querySelector('.event-feed__label').textContent = event ? event.text : 'No events yet';
            line.querySelector('.event-feed__position').textContent = event ? `${position + 1}/${events.length}` : '';
            line.querySelector('[data-feed="newer"]').disabled = position === 0;
            line.querySelector('[data-feed="older"]').disabled = position >= events.length - 1;
        });
        const time = (at) => new Date(at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        const text = (value) => value.replace(/[&<>"]/g, (c) => `&#${c.charCodeAt(0)};`);
        const panel = document.getElementById('event-panel');
        if (panel) {
            const page = newestFirst.slice(listStart, listStart + 5);
            const items = page.length
                ? page.map((e) => `<a class="menu__item event-feed__item" role="menuitem" href="${e.href}"><span class="event-feed__time">${time(e.at)}</span> ${text(e.text)}</a>`).join('')
                : '<p class="menu__item event-feed__item row__meta">No events yet</p>';
            const more = newestFirst.length > 5 ? `
                <div class="event-feed__foot">
                    <span class="event-feed__position row__meta">${listStart + 1}–${listStart + page.length} of ${newestFirst.length}</span>
                    ${steps('list', listStart === 0, listStart + 5 >= newestFirst.length)}
                </div>` : '';
            panel.innerHTML = items + more;
        }
        document.querySelectorAll('[data-count]').forEach((pill) => {
            const n = changed.filter((key) => key.startsWith(`${pill.dataset.count}|`)).length;
            pill.textContent = n;
            pill.hidden = n === 0;
        });
        document.querySelectorAll(ROWS).forEach((row) => {
            row.classList.toggle('row--changed', changed.includes(rowKey(row)));
        });
        // Sprint page: a closed fold tints its story's row when a work package in it
        // changed; an open fold tints the work package rows instead.
        document.querySelectorAll('[data-story-group]').forEach((group) => {
            const rows = [...group.querySelectorAll('[data-work-package]')];
            rows.forEach((row) => row.classList.toggle('row--changed', changed.includes(wpKey(row))));
            group.querySelector('[data-story-head]').classList.toggle('row--changed',
                !group.classList.contains('fold--open') && rows.some((row) => changed.includes(wpKey(row))));
        });
    }

    // Interacting with a changed item (any click in its row) takes its tint away
    // and lowers its tab's pill by one.
    document.addEventListener('click', (e) => {
        const wp = e.target.closest('[data-work-package]');
        const row = e.target.closest(ROWS);
        const key = wp ? wpKey(wp) : row ? rowKey(row) : null;
        if (!key || !changed.includes(key)) return;
        changed = changed.filter((k) => k !== key);
        store.set('mock-changed-v2', changed);
        renderFeed();
    });

    // One flash sequence on arrival, then still: restarting the class replays it.
    function flash() {
        document.querySelectorAll('.event-feed__line, .event-feed__bell').forEach((el) => {
            el.classList.remove('event-feed--flash');
            void el.offsetWidth;
            el.classList.add('event-feed--flash');
        });
    }

    function arrive() {
        const [tab, item, text, wp] = SAMPLE_EVENTS[events.length % SAMPLE_EVENTS.length];
        const event = { tab, item, wp, href: LIST[tab], text, at: Date.now() };
        events.push(event);
        // Counted until interacted with, also on the tab you are on: the tint shows which.
        keysOf(event).forEach((key) => { if (!changed.includes(key)) changed.push(key); });
        store.set('mock-events-v2', events);
        store.set('mock-changed-v2', changed);
        position = 0;
        listStart = 0;
        renderFeed();
        flash();
    }

    document.addEventListener('click', (e) => {
        const step = e.target.closest('[data-feed]');
        if (!step) return;
        const older = step.dataset.feed === 'older';
        if (step.dataset.feedTarget === 'list') {
            listStart = Math.max(0, Math.min(listStart + (older ? 5 : -5), events.length - 1));
        } else {
            position = Math.max(0, Math.min(position + (older ? 1 : -1), events.length - 1));
        }
        renderFeed();
    });
    renderFeed();

    // --- Mockup controls ---
    const controls = document.createElement('div');
    controls.className = 'mock-switch';
    controls.innerHTML = '<button data-simulate>Simulate event</button>';
    body.appendChild(controls);
    controls.querySelector('[data-simulate]').addEventListener('click', arrive);

    // --- Dropdown panels: [data-toggle="id"] shows/hides #id; a click elsewhere hides it ---
    document.addEventListener('click', (e) => {
        const toggle = e.target.closest('[data-toggle]');
        document.querySelectorAll('.account-menu__panel').forEach((p) => {
            if (!toggle || p.id !== toggle.dataset.toggle) { if (!e.target.closest('.account-menu__panel')) p.hidden = true; }
        });
        if (toggle) {
            const panel = document.getElementById(toggle.dataset.toggle);
            panel.hidden = !panel.hidden;
        }
    });

    // --- PROPOSED: the sprint page has two tabs: Sprint backlog, the one it
    // opens on, and Details (goal, Definition of Done and risks, one under the
    // other). The chosen tab is remembered for the session; a story's details
    // live in the backlog tab. ---
    const sprintTabs = [...document.querySelectorAll('[data-sprint-tab]')];
    if (sprintTabs.length) {
        const panels = { details: '[data-sprint-facts]', backlog: '[data-backlog]' };
        const pick = (key) => {
            sprintTabs.forEach((t) => {
                const on = t.dataset.sprintTab === key;
                t.classList.toggle('tabs__tab--active', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                document.querySelector(panels[t.dataset.sprintTab]).hidden = !on;
            });
            store.set('mock-sprint-tab', key);
        };
        pick(body.dataset.page === 'sprint-details' ? 'backlog' : store.get('mock-sprint-tab', 'backlog'));
        document.addEventListener('click', (e) => {
            const t = e.target.closest('[data-sprint-tab]');
            if (t) pick(t.dataset.sprintTab);
        });
    }

    // --- PROPOSED: the story page follows the sprint page: three tabs, Story
    // (description and criteria, the one it opens on), Comments and Requests.
    // The chosen tab is remembered for the session. ---
    const storyTabs = [...document.querySelectorAll('[data-story-tab]')];
    if (storyTabs.length) {
        const pick = (key) => {
            storyTabs.forEach((t) => {
                const on = t.dataset.storyTab === key;
                t.classList.toggle('tabs__tab--active', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                document.querySelector(`[data-story-panel="${t.dataset.storyTab}"]`).hidden = !on;
            });
            store.set('mock-story-tab', key);
        };
        pick(store.get('mock-story-tab', 'story'));
        document.addEventListener('click', (e) => {
            const t = e.target.closest('[data-story-tab]');
            if (t) pick(t.dataset.storyTab);
        });
    }

    // --- PROPOSED: the sprint backlog shows only the story titles. Clicking one
    // opens its body and closes the one open before; clicking it again closes it.
    // The open one is remembered for the session, so Details and back keep it. ---
    const groups = [...document.querySelectorAll('[data-story-group]')];
    if (groups.length) {
        const fallback = body.dataset.page === 'sprint-details' ? 0 : -1;
        const show = (index) => {
            groups.forEach((group, i) => {
                group.classList.toggle('fold--open', i === index);
                const panel = group.querySelector('.fold__body');
                if (panel) panel.hidden = i !== index;
            });
            store.set('mock-open-story', index);
            renderFeed();
        };
        show(store.get('mock-open-story', fallback));
        document.addEventListener('click', (e) => {
            const head = e.target.closest('[data-story-head]');
            if (!head) return;
            const index = groups.indexOf(head.closest('[data-story-group]'));
            show(groups[index].classList.contains('fold--open') ? -1 : index);
        });
    }

    // --- Clicks between states. Each page is the SPA's own markup for one state
    // (captured from the running app); a control that changes state in the SPA
    // goes to the page holding that state. [selector, page], first match wins. ---
    const tab = (text, page) => [`[role="tab"]`, page, (el) => el.textContent.includes(text)];
    const GO = {
        requests: [
            ['[data-request]', 'request.html'],
            ['button[aria-label="New request"]', 'request-new.html'],
            ['button[aria-label="Select requests to delete"]', 'requests-select.html'],
        ],
        request: [
            ['[data-request][aria-expanded="true"]', 'requests.html'],
            ['[data-request]', 'request.html'],
            ['button[aria-label="New request"]', 'request-new.html'],
            ['button[aria-label="Select requests to delete"]', 'requests-select.html'],
        ],
        'request-new': [['.modal__close', 'requests.html'], ['.modal [type="button"]', 'requests.html']],
        'requests-select': [['.page-bar button, .page-bar__end', 'requests.html']],
        stories: [['[data-story]', 'story.html']],
        sprints: [['[data-sprint]', 'sprint.html']],
        sprint: [['[data-story-group] [role="tab"]', 'sprint-details.html', (el) => el.textContent.includes('Details')]],
        'sprint-details': [['[data-story-group] [role="tab"]', 'sprint.html', (el) => !el.textContent.includes('Details')]],
        settings: [],
    };
    const SETTINGS = [
        tab('Definition', 'settings-dod.html'),
        tab('Authorisation', 'settings-members.html'),
        tab('tokens', 'settings-tokens.html'),
        tab('', 'settings.html'),
    ];
    const rules = body.dataset.page?.startsWith('settings') ? SETTINGS : GO[body.dataset.page] ?? [];
    document.addEventListener('click', (e) => {
        if (e.target.closest('.app-header, .mock-switch')) return;
        for (const [selector, page, test] of rules) {
            const el = e.target.closest(selector);
            if (el && (!test || test(el))) {
                e.preventDefault();
                location.href = page;
                return;
            }
        }
    });
    // Forms never submit in a mockup.
    document.addEventListener('submit', (e) => e.preventDefault());
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && document.querySelector('.modal-overlay') && body.dataset.back) location.href = body.dataset.back;
    });
})();

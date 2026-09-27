// Mockup behaviour: shared header + project menu, the colour switch, modals,
// tabs and clickable rows. No backend; nothing is saved.
(function () {
    const body = document.body;

    // --- Shared header (same markup as AppHeader.vue + ProjectDetail.vue) ---
    const header = document.getElementById('app-header');
    if (header) {
        const project = body.dataset.project !== 'none';
        header.outerHTML = `
            <header class="app-header${project ? '' : ' app-header--ruled'}">
                <div class="app-header__start">
                    <h1 class="app-header__title">${project ? 'Central Planning' : 'Projects'}</h1>
                    <div class="project-switcher">
                        <button type="button" class="btn" aria-label="Change project">
                            <svg class="project-switcher__icon" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><path d="M3 4.5 6 1.5l3 3M3 7.5l3 3 3-3" fill="none" stroke="currentColor" stroke-width="1.4"/></svg>
                        </button>
                    </div>
                </div>
                <a href="index.html" class="app-header__home" aria-label="Overview">
                    <img class="app-header__logo" src="../public/logo/memrego-logo-256x256.webp" alt="Memrego" height="40">
                </a>
                <div class="app-header__user">
                    <div class="account-menu">
                        <button type="button" class="btn account-menu__button" aria-label="Account" data-toggle="account-panel">
                            <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><circle cx="9" cy="6" r="3.2" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M2.5 16c1-3.2 3.5-4.8 6.5-4.8s5.5 1.6 6.5 4.8" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
                        </button>
                        <div class="card project-switcher__panel account-menu__panel" id="account-panel" hidden>
                            <div class="account-menu__who">
                                <div class="account-menu__name">erik.ros</div>
                                <div class="row__meta">erik.ros@devilsberg.com</div>
                                ${project ? '<div class="row__meta">Product owner on this project</div>' : ''}
                            </div>
                            <a class="project-switcher__item project-switcher__item--add" href="login.html">Log out</a>
                        </div>
                    </div>
                </div>
            </header>
            ${project ? menu(body.dataset.tab) : ''}`;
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
        return `<nav class="tabs" aria-label="Project">${items.map(([key, label, href]) =>
            `<a class="tabs__tab${key === active ? ' tabs__tab--active' : ''}" href="${href}">${label}</a>`).join('')}</nav>`;
    }

    // --- Icons: [data-icon="edit|delete|archive"] gets its glyph ---
    const ICONS = {
        edit: '<path d="M11.5 2.5l2 2L6 12H4v-2z M10 4l2 2" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>',
        delete: '<path d="M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.7 8.5h5.6l.7-8.5M7 7v4M9 7v4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>',
        next: '<path d="M4 4l4 4-4 4M8.5 4l4 4-4 4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
        previous: '<path d="M12 4L8 8l4 4M7.5 4L3.5 8l4 4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
        search: '<circle cx="7" cy="7" r="4.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M10.5 10.5L14 14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>',
        archive: '<path d="M2.5 3h11v3h-11zM3.5 6v7h9V6M6.5 8.5h3" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>',
    };
    document.querySelectorAll('[data-icon]').forEach((el) => {
        el.innerHTML = `<svg viewBox="0 0 16 16" aria-hidden="true">${ICONS[el.dataset.icon]}</svg>`;
    });

    // --- Colour switch: current tokens vs re-plugged ---
    const replug = document.getElementById('replug');
    let mode = 'current';
    try { mode = localStorage.getItem('mock-colours') || 'current'; } catch { /* private mode */ }
    const switcher = document.createElement('div');
    switcher.className = 'mock-switch';
    switcher.innerHTML = 'Colours <button data-mode="current">Current</button><button data-mode="replug">Re-plugged</button>';
    body.appendChild(switcher);
    function applyMode(m) {
        mode = m;
        if (replug) replug.disabled = m !== 'replug';
        switcher.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.mode === m)));
        try { localStorage.setItem('mock-colours', m); } catch { /* ignore */ }
    }
    switcher.addEventListener('click', (e) => { if (e.target.dataset.mode) applyMode(e.target.dataset.mode); });
    applyMode(mode);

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

    // --- Modals: [data-open="id"] shows #id, [data-close] or Escape or backdrop hides ---
    document.addEventListener('click', (e) => {
        const opener = e.target.closest('[data-open]');
        if (opener) {
            e.preventDefault();
            e.stopPropagation();
            // A button that both closes its modal and opens another hands over.
            if (opener.hasAttribute('data-close')) opener.closest('.modal-overlay').hidden = true;
            document.getElementById(opener.dataset.open).hidden = false;
            return;
        }
        if (e.target.closest('[data-close]') || e.target.classList.contains('modal-overlay')) {
            const overlay = e.target.closest('.modal-overlay');
            if (overlay) overlay.hidden = true;
            return;
        }
        // Whole-row links, unless the click was on a control inside the row.
        const row = e.target.closest('[data-href]');
        if (row && !e.target.closest('button, a, select, input, textarea, label')) {
            location.href = row.dataset.href;
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') document.querySelectorAll('.modal-overlay').forEach((m) => { m.hidden = true; });
    });

    // --- List/detail: [data-show="id"] selects its row and shows #id among [data-detail] panels ---
    document.querySelectorAll('[data-show]').forEach((row) => {
        row.addEventListener('click', () => {
            document.querySelectorAll('[data-show]').forEach((r) => r.classList.toggle('row--selected', r === row));
            document.querySelectorAll('[data-detail]').forEach((d) => { d.hidden = d.id !== row.dataset.show; });
        });
    });

    // --- Story picker: remember which "Add to story" button opened it, and write the
    //     picked story back onto that button ("" detaches). ---
    let storyButton = null;
    document.addEventListener('click', (e) => {
        const opener = e.target.closest('[data-story-button]');
        if (opener) {
            storyButton = opener;
            // "Remove from story" only makes sense when a story is attached.
            const t = opener.textContent.trim();
            document.querySelectorAll('[data-pick=""], [data-pick-sprint=""]').forEach((r) => {
                r.hidden = t === 'Add to story' || t === 'Add to sprint';
            });
        }
        // One picker pattern, two uses: data-pick (a story) and data-pick-sprint (a sprint).
        const pick = e.target.closest('[data-pick], [data-pick-sprint]');
        if (pick && storyButton) {
            const sprint = pick.hasAttribute('data-pick-sprint');
            const name = sprint ? pick.dataset.pickSprint : pick.dataset.pick;
            const label = sprint ? 'Sprint' : 'Story';
            storyButton.textContent = name ? `${label}: ${name}` : `Add to ${label.toLowerCase()}`;
            storyButton.title = name ? `${label}: ${name}` : '';
            storyButton.classList.toggle('btn--label', !!name);
            const overlay = pick.closest('.modal-overlay');
            if (overlay) overlay.hidden = true;
        }
    }, true);

    // Deep link: #id selects that item in a list/detail page.
    if (location.hash) {
        const row = document.querySelector(`[data-show="${location.hash.slice(1)}"]`);
        if (row) row.click();
    }

    // --- Tabs inside a page: [data-tab-target="id"] shows #id among its siblings ---
    document.querySelectorAll('[data-tab-target]').forEach((tab) => {
        tab.addEventListener('click', () => {
            const group = tab.closest('.tabs');
            group.querySelectorAll('[data-tab-target]').forEach((t) => {
                const on = t === tab;
                t.classList.toggle('tabs__tab--active', on);
                document.getElementById(t.dataset.tabTarget).hidden = !on;
            });
        });
    });

    // --- Close-sprint modal: the confirm enables once every select has a choice ---
    document.querySelectorAll('[data-decide]').forEach((dialog) => {
        const selects = dialog.querySelectorAll('select');
        const confirm = dialog.querySelector('[data-decide-confirm]');
        const update = () => {
            const left = [...selects].filter((s) => !s.value).length;
            confirm.disabled = left > 0;
            confirm.textContent = left > 0 ? `${left} left to decide` : 'Close sprint';
        };
        selects.forEach((s) => s.addEventListener('change', update));
        update();
    });
})();

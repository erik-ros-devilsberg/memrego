// npm run shots — sign in as the UI-check account (UiCheckSeeder), open every
// main screen of the demo project at phone (390px) and desktop (1280px) width,
// save a full-page screenshot of each, and fail when anything overflows
// (overflow.js). Drives headless Chromium over the DevTools protocol with
// Node's built-in WebSocket: nothing to install.
//
// Settings (environment first, then .env): SHOTS_CHROMIUM (the browser),
// SHOTS_BASE_URL (default APP_URL), UI_CHECK_EMAIL, UI_CHECK_PASSWORD,
// SHOTS_DIR (default storage/shots, gitignored), SHOTS_LOOKS (theme-mode pairs,
// comma-separated, default original-light; e.g. 2027-light,2027-dark).
import { spawn } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { homedir, tmpdir } from 'node:os';
import { join } from 'node:path';
import { findOverflow } from './overflow.js';

const WIDTHS = { phone: [390, 844], desktop: [1280, 900] };
const PROJECT = 'ui-check-demo';
const LOOKS = ['original-light', 'original-dark', '2027-light', '2027-dark'];

function settings() {
    const file = existsSync('.env') ? readFileSync('.env', 'utf8') : '';
    const fromFile = Object.fromEntries(file.split('\n')
        .map((l) => l.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/))
        .filter(Boolean)
        .map(([, k, v]) => [k, v.replace(/^["']|["']$/g, '')]));
    const get = (k, d) => process.env[k] || fromFile[k] || d;
    const chromium = get('SHOTS_CHROMIUM', 'chromium');
    return {
        chromium,
        // A snap browser can only use folders under ~/snap/<name>/.
        profile: chromium.includes('/snap/') ? join(homedir(), 'snap', 'chromium', 'common', 'memrego-shots-profile') : join(tmpdir(), 'memrego-shots-profile'),
        baseUrl: get('SHOTS_BASE_URL', get('APP_URL', 'http://localhost:8050')).replace(/\/$/, ''),
        email: get('UI_CHECK_EMAIL', 'ui-check@memrego.local'),
        password: get('UI_CHECK_PASSWORD'),
        dir: get('SHOTS_DIR', 'storage/shots'),
        looks: get('SHOTS_LOOKS', 'original-light').split(',').map((l) => l.trim()).filter(Boolean),
    };
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function launch(cfg) {
    rmSync(cfg.profile, { recursive: true, force: true });
    mkdirSync(cfg.profile, { recursive: true });
    const browser = spawn(cfg.chromium, [
        '--headless=new', '--disable-gpu', '--no-first-run', '--hide-scrollbars',
        '--remote-debugging-port=0', `--user-data-dir=${cfg.profile}`, 'about:blank',
    ], { stdio: 'ignore' });
    const portFile = join(cfg.profile, 'DevToolsActivePort');
    for (let i = 0; i < 100 && !existsSync(portFile); i++) await sleep(100);
    if (!existsSync(portFile)) throw new Error(`Chromium did not start (${cfg.chromium}). Set SHOTS_CHROMIUM.`);
    const [port, path] = readFileSync(portFile, 'utf8').trim().split('\n');
    return { browser, wsUrl: `ws://127.0.0.1:${port}${path}` };
}

// A minimal DevTools protocol client over one browser WebSocket (flat sessions).
function connect(wsUrl) {
    const ws = new WebSocket(wsUrl);
    let id = 0;
    const pending = new Map();
    const listeners = [];
    ws.onmessage = ({ data }) => {
        const msg = JSON.parse(data);
        if (msg.id && pending.has(msg.id)) {
            const { resolve, reject } = pending.get(msg.id);
            pending.delete(msg.id);
            msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result);
        } else {
            listeners.forEach((fn) => fn(msg));
        }
    };
    const send = (method, params = {}, sessionId) => new Promise((resolve, reject) => {
        const n = ++id;
        pending.set(n, { resolve, reject });
        ws.send(JSON.stringify({ id: n, method, params, sessionId }));
    });
    const once = (method, sessionId) => new Promise((resolve) => {
        const fn = (msg) => {
            if (msg.method === method && msg.sessionId === sessionId) {
                listeners.splice(listeners.indexOf(fn), 1);
                resolve(msg.params);
            }
        };
        listeners.push(fn);
    });
    return new Promise((resolve) => { ws.onopen = () => resolve({ send, once, close: () => ws.close() }); });
}

async function main() {
    const cfg = settings();
    if (!cfg.password) throw new Error('Set UI_CHECK_PASSWORD (and run UiCheckSeeder) first.');
    const unknown = cfg.looks.filter((l) => !LOOKS.includes(l));
    if (unknown.length || !cfg.looks.length) throw new Error(`SHOTS_LOOKS takes ${LOOKS.join(', ')}; got ${cfg.looks.join(', ') || 'nothing'}.`);
    mkdirSync(cfg.dir, { recursive: true });

    const { browser, wsUrl } = await launch(cfg);
    let cdp;
    try {
        cdp = await connect(wsUrl);
        await run(cfg, cdp);
    } finally {
        cdp?.close();
        browser.kill();
    }
}

async function run(cfg, cdp) {
    const { targetId } = await cdp.send('Target.createTarget', { url: 'about:blank' });
    const { sessionId } = await cdp.send('Target.attachToTarget', { targetId, flatten: true });
    const page = (method, params) => cdp.send(method, params, sessionId);
    await page('Page.enable');
    await page('Runtime.enable');

    const evaluate = async (expression) => {
        const { result, exceptionDetails } = await page('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (exceptionDetails) throw new Error(exceptionDetails.exception?.description ?? exceptionDetails.text);
        return result.value;
    };
    // Each screen starts fresh: what the SPA remembers for the session (a
    // chosen tab, an open story) must not carry over from the screen before.
    const goto = async (path) => {
        await evaluate('try { sessionStorage.clear(); } catch {}');
        const loaded = cdp.once('Page.loadEventFired', sessionId);
        await page('Page.navigate', { url: cfg.baseUrl + path });
        await loaded;
        await sleep(1500); // the SPA fetches and renders after load
        // On a busy machine that takes longer: give a page still loading up to 15s more.
        for (let i = 0; i < 30 && await evaluate(`/Loading/.test(document.body.innerText)`); i++) await sleep(500);
        await sleep(300);
    };
    const size = (w, h) => page('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile: w < 600 });

    const findings = [];
    // The original light look keeps the plain file names; another look prefixes its own.
    const shoot = async (screen, name, [w, h], look = 'original-light') => {
        const problems = await evaluate(`(${findOverflow.toString()})(document, window, ${w})`);
        problems.forEach((p) => findings.push({ screen, look, width: w, ...p }));
        const { contentSize } = await page('Page.getLayoutMetrics');
        await size(w, Math.max(h, Math.ceil(contentSize.height)));
        const { data } = await page('Page.captureScreenshot', { format: 'png' });
        const prefix = look === 'original-light' ? '' : `${look}-`;
        writeFileSync(join(cfg.dir, `${prefix}${screen}-${name}.png`), Buffer.from(data, 'base64'));
        await size(w, h);
    };

    // The sign-in screen, signed out.
    for (const [name, dims] of Object.entries(WIDTHS)) {
        await size(...dims);
        await goto('/login');
        await shoot('sign-in', name, dims);
    }

    // Sign in through the SPA's own form.
    await size(...WIDTHS.desktop);
    await goto('/login');
    await evaluate(`(() => {
        const set = (name, value) => { const el = document.querySelector('input[name="' + name + '"]'); el.value = value; el.dispatchEvent(new Event('input', { bubbles: true })); };
        set('email', ${JSON.stringify(cfg.email)}); set('password', ${JSON.stringify(cfg.password)});
        document.querySelector('form').requestSubmit();
    })()`);
    await sleep(2500);
    if ((await evaluate('location.pathname')) === '/login') throw new Error('Sign-in failed: check UI_CHECK_EMAIL / UI_CHECK_PASSWORD and the seeder.');

    // What to open: discovered from the API, so it follows the seeded data.
    const api = (path) => evaluate(`fetch(${JSON.stringify(path)}, { headers: { Accept: 'application/json' } }).then((r) => r.json())`);
    const base = `/projects/${PROJECT}`;
    // A stakeholder reads no sprints (403): the sprint screens are still opened,
    // to show they send the viewer back to the project dashboard.
    const sprints = (await api(`/api/${base.slice(1)}/sprints`)).data ?? [];
    const running = sprints.find((s) => s.status === 'in_progress') ?? { slug: 'not-visible' };
    const stories = (await api(`/api/${base.slice(1)}/stories`)).data ?? [];
    const story = stories.find((s) => s.status === 'in_sprint') ?? stories[0] ?? { slug: 'none' };
    const requests = (await api(`/api/${base.slice(1)}/submissions`)).data ?? [];
    const newRequest = requests.find((r) => r.status === 'new' && !r.user_story);
    // The UI-check account's own settings, through the SPA's API (CSRF as the SPA sends it).
    const put = (path, body) => evaluate(`(async () => {
        const token = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
        const r = await fetch(${JSON.stringify(path)}, { method: 'PUT', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: ${JSON.stringify(JSON.stringify(body))} });
        if (!r.ok) throw new Error('PUT ${path}: ' + r.status);
    })()`);
    const wear = async (look) => {
        const [theme, mode] = look.split('-');
        await put('/api/theme', { theme });
        await put('/api/colour-mode', { colour_mode: mode });
    };
    const click = (selector) => `document.querySelector(${JSON.stringify(selector)})?.click()`;

    const screens = [
        ['overview', '/'],
        ['project-dashboard', base],
        ['requests', `${base}/requests`],
        ['request-open', `${base}/requests${requests[0] ? `?request=${requests[0].id}` : ''}`],
        ['request-new', `${base}/requests`, click('button[aria-label="New request"]')],
        // A new request's Add to story overlay: the seeded stories run to more than one page.
        ['story-picker', `${base}/requests${newRequest ? `?request=${newRequest.id}` : ''}`, click('button[aria-label="Add to story"]')],
        ['requests-select', `${base}/requests`, click('button[aria-label="Select requests to delete"]') + `; document.querySelectorAll('[data-request] input[type="checkbox"]')[1]?.click()`],
        ['stories', `${base}/stories`],
        ['story-page', `${base}/stories/${story.slug}`],
        ['sprints', `${base}/sprints`],
        ['sprint-page', `${base}/sprints/${running.slug}`],
        // The first story open on its Details; then the page's own Details tab.
        ['sprint-backlog-details', `${base}/sprints/${running.slug}`, `document.querySelector('[data-story-head]')?.click(); [...document.querySelector('[data-story-group]').querySelectorAll('[role="tab"]')].find((b) => b.textContent.trim() === 'Details')?.click()`],
        ['sprint-details', `${base}/sprints/${running.slug}`, `[...document.querySelectorAll('[data-sprint-bar] [role="tab"]')].find((t) => t.textContent.trim() === 'Details')?.click()`],
        ['settings', `${base}/settings`],
        ['settings-dod', `${base}/settings`, `[...document.querySelectorAll('[role="tab"]')].find((t) => t.textContent.includes('Definition'))?.click()`],
        ['settings-repositories', `${base}/settings`, `[...document.querySelectorAll('[role="tab"]')].find((t) => t.textContent.includes('Repositories'))?.click()`],
        ['settings-members', `${base}/settings`, `[...document.querySelectorAll('[role="tab"]')].find((t) => t.textContent.includes('Authorisation'))?.click()`],
        ['settings-tokens', `${base}/settings`, `[...document.querySelectorAll('[role="tab"]')].find((t) => t.textContent.includes('tokens'))?.click()`],
        ['chat', `${base}/chat`],
        ['account-menu', base, click('button[aria-label="Account"]')],
        ['project-switcher', base, click('.project-switcher__button')],
        ['two-factor-setup', '/two-factor/setup'],
    ];

    try {
        for (const look of cfg.looks) {
            await wear(look);
            for (const [name, dims] of Object.entries(WIDTHS)) {
                await size(...dims);
                for (const [screen, path, action] of screens) {
                    await goto(path);
                    if (action) {
                        await evaluate(action);
                        await sleep(700);
                    }
                    await shoot(screen, name, dims, look);
                }
            }
        }
    } finally {
        // Leave the account as the seeder made it.
        await wear('original-light');
    }

    writeFileSync(join(cfg.dir, 'findings.json'), JSON.stringify(findings, null, 2));

    console.log(`${(screens.length * cfg.looks.length + 1) * 2} screenshots in ${cfg.dir}`);
    if (findings.length) {
        console.log(`\n${findings.length} overflow problem(s):`);
        findings.forEach((f) => console.log(`  ${f.screen} (${f.look}) @${f.width}px  ${f.element}${f.container ? ` in ${f.container}` : ''}: ${f.problem}`));
        process.exitCode = 1;
    } else {
        console.log('No overflow.');
    }
}

main().catch((e) => {
    console.error(e.message);
    process.exitCode = 2;
});

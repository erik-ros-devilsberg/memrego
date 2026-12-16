// The installation store: the brand an admin sets once for the whole
// installation (the palette colours that differ from the default, and the
// logo), and its DBADB licence (whether it is active and through when; null
// until known), and the installation code a licence is bought for (null until
// asked for). It starts from what the SPA shell carries (`#installation`), so the
// sign-in page has the logo before anyone signs in; the Installation page loads
// it again for `can`. It also carries the largest image one may upload
// (`uploads.image_max_mb`, the server's `limits.image_max_mb`), so a form
// refuses a too-large file before sending it. Every write applies the answer and re-applies the colours
// to this page (the shell's `<style id="brand">`); other tabs see the new brand
// on their next page load. The brand belongs to no project, so nothing is pushed.
import { defineStore } from 'pinia';
import { apiDelete, apiGet, apiPatch, apiPost, apiPut } from '../../../shared/api.js';

// The brand colours, in the order the page shows them (Installation::PALETTE).
export const PALETTE = ['pitch-black', 'pale-oak', 'rosy-copper', 'oak-brown'];

function fromShell() {
    const tag = typeof document === 'undefined' ? null : document.getElementById('installation');
    try {
        return tag ? JSON.parse(tag.textContent) : {};
    } catch {
        return {};
    }
}

// The colours as the shell writes them: `html:root` outranks app.css's `:root`.
// The values are the server's validated hex.
function applyPalette(palette) {
    let style = document.getElementById('brand');
    const rules = Object.entries(palette).map(([name, hex]) => `--${name}:${hex}`).join(';');
    if (!rules) {
        style?.remove();
        return;
    }
    if (!style) {
        style = document.createElement('style');
        style.id = 'brand';
        document.head.appendChild(style);
    }
    style.textContent = `html:root{${rules}}`;
}

export const useInstallationStore = defineStore('installation', {
    state: () => {
        const shell = fromShell();
        return {
            palette: shell.palette ?? {},
            logo: shell.logo ?? null,
            license: shell.license ?? null,
            code: null,
            imageMaxMb: shell.uploads?.image_max_mb ?? 3,
            can: {},
            loaded: false,
            error: false,
        };
    },

    getters: {
        logoUrl: (state) => state.logo?.url ?? null,
        // Only a known answer counts: no reminder while the licence is unknown.
        unlicensed: (state) => state.license?.active === false,
    },

    actions: {
        apply(row) {
            this.palette = row.palette ?? {};
            this.logo = row.logo ?? null;
            this.license = row.license ?? null;
            this.code = row.code ?? null;
            this.imageMaxMb = row.uploads?.image_max_mb ?? this.imageMaxMb;
            this.can = row.can ?? {};
            applyPalette(this.palette);
            return row;
        },

        // Fresh each time the Installation page opens, for `can`.
        async load() {
            this.error = false;
            try {
                this.apply((await apiGet('/api/installation')).data);
                this.loaded = true;
            } catch {
                this.error = true;
            }
        },

        // The whole palette: what is not in it is the default. Throws on a refusal.
        async savePalette(palette) {
            return this.apply((await apiPatch('/api/installation', { palette })).data);
        },

        async uploadLogo(file) {
            const form = new FormData();
            form.append('logo', file);
            return this.apply((await apiPost('/api/installation/logo', form)).data);
        },

        async removeLogo() {
            return this.apply((await apiDelete('/api/installation/logo')).data);
        },

        // The installation code; the server makes it the first time. Throws on a failure.
        async loadCode() {
            return this.apply((await apiPost('/api/installation/code')).data);
        },

        // The licence code and date from the website. Throws on a refusal.
        async enterLicense(code, date) {
            return this.apply((await apiPut('/api/installation/license', { code, date })).data);
        },

        async removeLicense() {
            return this.apply((await apiDelete('/api/installation/license')).data);
        },
    },
});

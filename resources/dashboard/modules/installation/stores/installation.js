// The installation store: the brand an admin sets once for the whole
// installation (the palette colours that differ from the default, and the
// logo). It starts from what the SPA shell carries (`#installation`), so the
// sign-in page has the logo before anyone signs in; the Installation page loads
// it again for `can`. Every write applies the answer and re-applies the colours
// to this page (the shell's `<style id="brand">`); other tabs see the new brand
// on their next page load. The brand belongs to no project, so nothing is pushed.
import { defineStore } from 'pinia';
import { apiDelete, apiGet, apiPatch, apiPost } from '../../../shared/api.js';

// The brand colours, in the order the page shows them (Installation::PALETTE).
export const PALETTE = ['pitch-black', 'pale-oak', 'cerulean', 'rosy-copper', 'oak-brown'];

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
            can: {},
            loaded: false,
            error: false,
        };
    },

    getters: {
        logoUrl: (state) => state.logo?.url ?? null,
    },

    actions: {
        apply(row) {
            this.palette = row.palette ?? {};
            this.logo = row.logo ?? null;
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
    },
});

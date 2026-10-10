// The router guard: no app screen renders before the API has said who is
// signed in. A signed-out visitor goes to sign in with the page they asked for
// as `?redirect=`; a signed-in user never sees the sign-in screens. A session
// lost mid-use (api.js 401/419) sends the user to sign in from where they are.
import { onAuthLost } from '../../shared/api.js';

export function installAuthGuard(router, auth) {
    router.beforeEach(async (to) => {
        await auth.boot();
        if (to.meta.public) {
            return auth.user ? '/' : true;
        }
        return auth.user ? true : { name: 'login', query: { redirect: to.fullPath } };
    });

    onAuthLost(() => {
        // The boot's own 401 is the guard's business, not a lost session.
        if (!auth.checked) {
            return;
        }
        auth.lost();
        const current = router.currentRoute.value;
        if (!current.meta.public) {
            router.push({ name: 'login', query: { redirect: current.fullPath } });
        }
    });
}

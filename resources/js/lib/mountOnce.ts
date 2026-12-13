/**
 * Returns a callback that runs `mount` the first time it is called, and does nothing after.
 *
 * app.ts passes it as laravel-vue-i18n's `onLoad`, so the app mounts only once the active
 * locale's translations are in. Mounting earlier leaves raw keys on first paint, and code that
 * reads text once at mount (radix-vue's checkbox aria-label, for one) keeps them (#996).
 * `onLoad` also fires on each locale switch; those calls do nothing here.
 */
export function mountOnce(mount: () => void): () => void {
    let mounted = false;

    return () => {
        if (mounted) {
            return;
        }

        mounted = true;
        mount();
    };
}

// The "is this person already on file?" search that Add member (#1215) and Add donor (#1210) run as
// the names and email are typed (ADR-0038 §5, §16). A beat after the last key, the page's optional
// matches prop is asked for by partial reload (ADR-0005); both names, or an email, are needed.
// `preserveUrl` keeps the search out of the address bar. `searched` says the matches answer what
// the form holds now; it clears when the search is too thin, and `reset` clears it on reopen.
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

export function usePersonMatches(
    fields: () => { first_name: string; last_name: string; email: string },
    prop: string,
    params: (first: string, last: string, email: string) => Record<string, string>,
) {
    const searched = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;

    watch(
        () => {
            const { first_name, last_name, email } = fields();
            return [first_name.trim(), last_name.trim(), email.trim()] as const;
        },
        ([first, last, email]) => {
            clearTimeout(timer);
            if ((first === '' || last === '') && email === '') {
                searched.value = false;
                return;
            }
            timer = setTimeout(() => {
                router.reload({
                    only: [prop],
                    data: params(first, last, email),
                    preserveUrl: true,
                    onSuccess: () => (searched.value = true),
                });
            }, 300);
        },
    );

    const reset = () => {
        clearTimeout(timer);
        searched.value = false;
    };

    return { searched, reset };
}

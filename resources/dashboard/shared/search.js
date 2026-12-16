import { onUnmounted, reactive, watch } from 'vue';

// A list's search box: what is typed is applied 300 ms after typing stops, or
// at once with `now` (Enter, the search button). `applied` reads the search the
// list shows now, which the box follows; `apply` sets it. `stop` drops a search
// still waiting, for when another filter changes first.
export function useSearch(applied, apply) {
    const search = reactive({ typed: applied() });
    let timer = null;

    const stop = () => clearTimeout(timer);
    function now() {
        stop();
        apply(search.typed);
    }
    function type(value) {
        search.typed = value;
        stop();
        timer = setTimeout(now, 300);
    }

    watch(applied, (value) => { search.typed = value; });
    onUnmounted(stop);

    return { search, type, now, stop };
}

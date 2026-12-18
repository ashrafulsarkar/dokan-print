import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Live updates without WebSockets (§3.1-4): poll the static signal file every 3 seconds
 * and call `onChange` only when its number changes. Pauses while the tab is hidden.
 */
export function useSignal(
    url: () => string | null | undefined,
    initial: number,
    onChange: (v: number) => void,
    intervalMs = 3000,
) {
    const version = ref(initial);
    /** True after two misses in a row: the server cannot be reached from here. */
    const unreachable = ref(false);
    let misses = 0;
    let timer: ReturnType<typeof setTimeout> | null = null;
    let stopped = false;

    async function tick() {
        const target = url();

        if (target && document.visibilityState === 'visible') {
            try {
                const res = await fetch(`${target}?t=${Date.now()}`, {
                    cache: 'no-store',
                });
                misses = 0;
                unreachable.value = false;
                if (res.ok) {
                    const v = Number((await res.json()).v ?? 0);
                    if (v !== version.value) {
                        version.value = v;
                        onChange(v);
                    }
                }
            } catch {
                // Offline for a moment: try again next tick.
                misses++;
                unreachable.value = misses >= 2;
            }
        }

        if (!stopped) {
            timer = setTimeout(tick, intervalMs);
        }
    }

    onMounted(() => {
        timer = setTimeout(tick, intervalMs);
    });

    onBeforeUnmount(() => {
        stopped = true;
        if (timer) {
            clearTimeout(timer);
        }
    });

    return { version, unreachable };
}

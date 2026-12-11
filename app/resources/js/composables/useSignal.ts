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
    let timer: ReturnType<typeof setTimeout> | null = null;
    let stopped = false;

    async function tick() {
        const target = url();

        if (target && document.visibilityState === 'visible') {
            try {
                const res = await fetch(`${target}?t=${Date.now()}`, {
                    cache: 'no-store',
                });
                if (res.ok) {
                    const v = Number((await res.json()).v ?? 0);
                    if (v !== version.value) {
                        version.value = v;
                        onChange(v);
                    }
                }
            } catch {
                /* offline for a moment — try again next tick */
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

    return { version };
}

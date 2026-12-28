import { onBeforeUnmount, onMounted, ref } from 'vue';
import { pushSocket } from '@/lib/pushSocket';

/** How often the file is read anyway while push is connected (a lost message). */
const SAFETY_MS = 5 * 60 * 1000;

/**
 * Live updates (§3.1-4): read the static signal file and call `onChange` only when its
 * number changes. With a push address the file is read when the push Worker says so, in a
 * hidden tab too; without one, or while it is not connected, every 3 seconds in a visible tab.
 */
export function useSignal(
    url: () => string | null | undefined,
    initial: number,
    onChange: (v: number) => void,
    push?: () => string | null | undefined,
    intervalMs = 3000,
) {
    const version = ref(initial);
    /** True after two misses in a row: the server cannot be reached from here. */
    const unreachable = ref(false);
    let misses = 0;
    let timer: ReturnType<typeof setTimeout> | null = null;
    let stopped = false;
    let socket: ReturnType<typeof pushSocket> | null = null;
    let woken = false;
    let reading = false;
    let lastRead = 0;

    async function read() {
        const target = url();
        if (!target || reading) {
            return;
        }
        reading = true;
        woken = false;
        lastRead = Date.now();
        try {
            const res = await fetch(`${target}?t=${Date.now()}`, {
                cache: 'no-store',
            });
            misses = 0;
            unreachable.value = false;
            if (res.ok) {
                const v = Number((await res.json()).v ?? 0);
                if (!stopped && v !== version.value) {
                    version.value = v;
                    onChange(v);
                }
            }
        } catch {
            // Offline for a moment: try again next tick.
            misses++;
            unreachable.value = misses >= 2;
        }
        reading = false;
    }

    async function tick() {
        const quiet =
            socket?.connected() &&
            misses === 0 &&
            Date.now() - lastRead < SAFETY_MS;

        if (woken || (!quiet && document.visibilityState === 'visible')) {
            await read();
        }

        if (!stopped) {
            timer = setTimeout(tick, intervalMs);
        }
    }

    onMounted(() => {
        timer = setTimeout(tick, intervalMs);
        const address = push?.();
        if (address) {
            socket = pushSocket(address, () => {
                woken = true;
                void read();
            });
        }
    });

    onBeforeUnmount(() => {
        stopped = true;
        socket?.close();
        if (timer) {
            clearTimeout(timer);
        }
    });

    return { version, unreachable };
}

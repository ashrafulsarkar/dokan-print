import { onBeforeUnmount, onMounted, ref } from 'vue';
import { localAgent } from '@/lib/localAgent';
import type { SkippedChange } from '@/lib/localAgent';
import type { BoardOrder } from '@/types/dokan';

/**
 * Keep the print agent's local copy of the open orders (decision 99) at hand: ask the
 * agent every few seconds how far it has synced, and fetch the orders only when that
 * moves, or when a change made here offline (decision 100) moved the board. `board` is
 * null while this computer has no agent, or it does not answer.
 */
export function useLocalBoard(intervalMs = 3000) {
    const board = ref<{
        orders: BoardOrder[];
        cursor: number;
        rev: number;
        pending: number;
        skipped: SkippedChange[];
        syncedAt: string | null;
    } | null>(null);
    let timer: ReturnType<typeof setTimeout> | null = null;
    let stopped = false;

    async function refresh() {
        try {
            const status = await localAgent.status();
            const moved =
                !board.value ||
                board.value.cursor !== status.cursor ||
                board.value.rev !== status.rev;
            board.value = {
                orders: moved ? await localAgent.orders() : board.value!.orders,
                cursor: status.cursor,
                rev: status.rev,
                pending: status.pending,
                skipped: status.skipped,
                syncedAt: status.synced_at,
            };
        } catch {
            // No agent on this computer (a phone, another PC), or it is closed.
            board.value = null;
        }
    }

    async function tick() {
        if (document.visibilityState === 'visible') {
            await refresh();
        }

        if (!stopped) {
            timer = setTimeout(tick, intervalMs);
        }
    }

    onMounted(() => void tick());

    onBeforeUnmount(() => {
        stopped = true;
        if (timer) {
            clearTimeout(timer);
        }
    });

    return { board, refresh };
}

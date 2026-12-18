import type { InjectionKey } from 'vue';
import type { BoardOrder } from '@/types/dokan';

/**
 * The print agent's local copy of the shop's orders (decision 99), served on this
 * computer only. It answers the shop's own website and nobody else.
 */
export const LOCAL_AGENT = 'http://127.0.0.1:17580/v1';

/** A change made offline that the server turned down: the order had moved on meanwhile. */
export type SkippedChange = {
    client_ref: string;
    order_id: number;
    token_no: number | null;
    action: StatusAction;
    reason: string;
    at: string;
};

export type LocalStatus = {
    cursor: number;
    /** Goes up when the board changed here without a pull (a change queued, sent or turned down). */
    rev: number;
    /** Changes made offline, still waiting to be sent. */
    pending: number;
    skipped: SkippedChange[];
    synced_at: string | null;
    version: string;
};

/** The status changes that also work without internet (decision 100). */
export type StatusAction = 'problem' | 'ready' | 'delivered' | 'cancel';

async function call<T>(
    path: string,
    init: RequestInit = {},
    timeoutMs = 1500,
): Promise<T> {
    const res = await fetch(`${LOCAL_AGENT}${path}`, {
        cache: 'no-store',
        signal: AbortSignal.timeout(timeoutMs),
        ...init,
    });
    if (!res.ok) {
        throw new Error(`local agent ${res.status}`);
    }

    return (await res.json()) as T;
}

const post = <T>(path: string, body: unknown) =>
    call<T>(path, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    });

export const localAgent = {
    status: () => call<LocalStatus>('/status'),
    orders: () => call<BoardOrder[]>('/orders'),
    history: (q: string, limit = 30) =>
        call<BoardOrder[]>(
            `/history?q=${encodeURIComponent(q)}&limit=${limit}`,
        ),
    /** Queue a status change; the agent sends it when the internet is back. */
    act: (
        orderId: number,
        action: StatusAction,
        data: { message?: string; reason?: string } = {},
    ) =>
        post<{ client_ref: string }>('/actions', {
            order_id: orderId,
            action,
            ...data,
        }),
    clearSkipped: () => post<object>('/skipped/clear', {}),
};

/**
 * Which copy of the board to show. Both count changes on the same per-shop sequence:
 * the server's page knows its own number, the agent its cursor. The newer one wins
 * whole, never mixed, so a closed order cannot linger from the older copy. On a tie
 * the local copy wins (local-first).
 */
export function pickBoard(
    server: { orders: BoardOrder[]; seq: number },
    local: { orders: BoardOrder[]; cursor: number } | null,
): { orders: BoardOrder[]; source: 'local' | 'server' } {
    if (local && local.cursor >= server.seq) {
        return { orders: local.orders, source: 'local' };
    }

    return { orders: server.orders, source: 'server' };
}

/**
 * Where a status change goes. Through the agent's queue when the server cannot be
 * reached, and also while earlier offline changes still wait there, so they reach the
 * server in the order the shop made them. Otherwise straight to the server.
 */
export function viaAgent(
    local: { pending: number } | null,
    serverUnreachable: boolean,
): boolean {
    return !!local && (serverUnreachable || local.pending > 0);
}

/** Given by the order board to its cards: make a status change, online or not. */
export type StatusChange = (
    orderId: number,
    action: StatusAction,
    data?: { message?: string; reason?: string },
    onDone?: () => void,
) => void;

export const statusChangeKey: InjectionKey<StatusChange> =
    Symbol('statusChange');

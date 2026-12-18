import { describe, expect, it } from 'vitest';
import type { BoardOrder } from '@/types/dokan';
import { pickBoard, viaAgent } from './localAgent';

const order = (id: number) => ({ id }) as unknown as BoardOrder;

describe('pickBoard', () => {
    it('shows the local copy when it has caught up with the server', () => {
        const local = { orders: [order(1)], cursor: 7 };
        expect(pickBoard({ orders: [order(2)], seq: 7 }, local)).toEqual({
            orders: [order(1)],
            source: 'local',
        });
    });

    it('shows the server right after an action, until the agent syncs', () => {
        const local = { orders: [order(1)], cursor: 6 };
        expect(pickBoard({ orders: [order(2)], seq: 7 }, local).source).toBe(
            'server',
        );
    });

    it('falls back to the server page without an agent', () => {
        expect(pickBoard({ orders: [order(2)], seq: 0 }, null).source).toBe(
            'server',
        );
    });
});

describe('viaAgent', () => {
    it('queues in the agent when the server cannot be reached', () => {
        expect(viaAgent({ pending: 0 }, true)).toBe(true);
    });

    it('keeps queueing while earlier offline changes wait, so they stay in order', () => {
        expect(viaAgent({ pending: 2 }, false)).toBe(true);
    });

    it('goes straight to the server when online and nothing waits', () => {
        expect(viaAgent({ pending: 0 }, false)).toBe(false);
    });

    it('cannot queue without an agent on this computer', () => {
        expect(viaAgent(null, true)).toBe(false);
    });
});

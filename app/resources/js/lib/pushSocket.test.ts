import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import { pushSocket } from './pushSocket';

class FakeSocket {
    static all: FakeSocket[] = [];
    sent: string[] = [];
    onopen?: () => void;
    onclose?: () => void;
    onmessage?: (e: { data: string }) => void;
    constructor(public url: string) {
        FakeSocket.all.push(this);
    }
    send(m: string) {
        this.sent.push(m);
    }
    close() {}
}

beforeEach(() => {
    FakeSocket.all = [];
    vi.useFakeTimers();
    vi.stubGlobal('WebSocket', FakeSocket);
});
afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

test('wakes on connect and on "changed", not on a pong', () => {
    const wake = vi.fn();
    const push = pushSocket('wss://x', wake);
    const [ws] = FakeSocket.all;
    expect(push.connected()).toBe(false);
    ws.onopen!();
    expect(push.connected()).toBe(true);
    ws.onmessage!({ data: 'pong' });
    expect(wake).toHaveBeenCalledTimes(1);
    ws.onmessage!({ data: 'changed' });
    expect(wake).toHaveBeenCalledTimes(2);
    push.close();
});

test('an unanswered ping counts as lost, and it connects again', () => {
    const push = pushSocket('wss://x', () => {});
    const [ws] = FakeSocket.all;
    ws.onopen!();
    vi.advanceTimersByTime(15000);
    expect(ws.sent).toEqual(['ping']);
    ws.onmessage!({ data: 'pong' });
    vi.advanceTimersByTime(15000);
    expect(push.connected()).toBe(true);
    vi.advanceTimersByTime(15000);
    expect(push.connected()).toBe(false);
    vi.advanceTimersByTime(5000);
    expect(FakeSocket.all).toHaveLength(2);
    push.close();
});

test('close stops reconnecting', () => {
    const push = pushSocket('wss://x', () => {});
    FakeSocket.all[0].onopen!();
    push.close();
    vi.advanceTimersByTime(200000);
    expect(FakeSocket.all).toHaveLength(1);
});

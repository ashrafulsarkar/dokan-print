/**
 * Keeps one WebSocket to the push Worker (/push) open. A message only means "the signal
 * file changed"; `onWake` also runs after every (re)connect, for changes missed meanwhile.
 */
export function pushSocket(
    url: string,
    onWake: () => void,
    { pingMs = 15000, retryMs = 3000, maxRetryMs = 60000 } = {},
) {
    let socket: WebSocket | null = null;
    let ping: ReturnType<typeof setInterval> | undefined;
    let retry: ReturnType<typeof setTimeout> | undefined;
    let delay = retryMs;
    let connected = false;
    let stopped = false;

    /** The socket is gone, whether it said so or not. */
    function lost(ws: WebSocket) {
        if (socket !== ws) {
            return;
        }
        socket = null;
        connected = false;
        clearInterval(ping);
        ws.close();
        if (!stopped) {
            retry = setTimeout(open, delay * (0.75 + Math.random() / 2));
            delay = Math.min(delay * 2, maxRetryMs);
        }
    }

    function open() {
        let ws: WebSocket;
        try {
            ws = new WebSocket(url);
        } catch {
            return; // Not possible in this browser: polling goes on.
        }
        socket = ws;
        let waiting = false;
        ws.onopen = () => {
            connected = true;
            onWake();
            // A dead line does not close by itself: no answer to the last ping means lost.
            ping = setInterval(() => {
                if (waiting) {
                    lost(ws);
                } else {
                    waiting = true;
                    ws.send('ping');
                }
            }, pingMs);
        };
        ws.onmessage = (e) => {
            waiting = false;
            delay = retryMs;
            if (e.data === 'changed') {
                onWake();
            }
        };
        ws.onclose = () => lost(ws);
        ws.onerror = () => lost(ws);
    }

    open();

    return {
        connected: () => connected,
        close() {
            stopped = true;
            clearTimeout(retry);
            if (socket) {
                lost(socket);
            }
        },
    };
}

/**
 * Wakes print agents and dashboards the moment something changes in their shop.
 *
 * It carries no data at all: a message only means "read your signal file now"
 * (app/Services/SignalService.php). If this Worker is down, they poll that file as before.
 *
 *   GET  /ws/{token}?k={hmac}  WebSocket, one room per shop token
 *   POST /bump {"tokens": []}  from the Laravel server, with the shared secret
 */
import { DurableObject } from 'cloudflare:workers';

const TOKEN = /^[0-9a-f]{32}$/;
const MAX_TOKENS = 100;
/** A shop has a few screens. More than this are left-overs or abuse: the oldest go. */
const MAX_SOCKETS = 30;

const encoder = new TextEncoder();

const key = (secret) =>
    crypto.subtle.importKey(
        'raw',
        encoder.encode(secret),
        { name: 'HMAC', hash: 'SHA-256' },
        false,
        ['sign', 'verify'],
    );

/** Constant-time check of a hex HMAC-SHA256. */
async function signed(secret, message, hex) {
    if (!/^[0-9a-f]{64}$/.test(hex ?? '')) {
        return false;
    }
    const bytes = Uint8Array.from(hex.match(/../g), (b) => parseInt(b, 16));

    return crypto.subtle.verify('HMAC', await key(secret), bytes, encoder.encode(message));
}

/** Constant-time comparison of two strings, whatever their length. */
async function same(secret, a, b) {
    const k = await key(secret);

    return crypto.subtle.verify(
        'HMAC',
        k,
        await crypto.subtle.sign('HMAC', k, encoder.encode(a)),
        encoder.encode(b),
    );
}

export default {
    async fetch(request, env) {
        const url = new URL(request.url);

        if (!env.PUSH_SECRET) {
            return new Response('PUSH_SECRET is not set', { status: 503 });
        }

        if (url.pathname === '/') {
            return new Response('ok');
        }

        if (url.pathname === '/bump' && request.method === 'POST') {
            if (!(await same(env.PUSH_SECRET, request.headers.get('Authorization') ?? '', `Bearer ${env.PUSH_SECRET}`))) {
                return new Response('Forbidden', { status: 403 });
            }
            const body = await request.json().catch(() => null);
            const tokens = body?.tokens;
            if (!Array.isArray(tokens) || tokens.length > MAX_TOKENS || !tokens.every((t) => typeof t === 'string' && TOKEN.test(t))) {
                return new Response('Bad request', { status: 400 });
            }
            await Promise.all([...new Set(tokens)].map((t) => env.ROOMS.getByName(t).wake()));

            return new Response(null, { status: 204 });
        }

        const token = url.pathname.match(/^\/ws\/([^/]+)$/)?.[1];
        if (token && TOKEN.test(token)) {
            if (request.headers.get('Upgrade')?.toLowerCase() !== 'websocket') {
                return new Response('Expected a WebSocket', { status: 426 });
            }
            // Checked before the room is touched, so made-up tokens never create one.
            if (!(await signed(env.PUSH_SECRET, `ws:${token}`, url.searchParams.get('k')))) {
                return new Response('Forbidden', { status: 403 });
            }

            return env.ROOMS.getByName(token).fetch(request);
        }

        return new Response('Not found', { status: 404 });
    },
};

/** The open connections of one shop. Sleeps (hibernates) while nothing happens. */
export class Room extends DurableObject {
    constructor(ctx, env) {
        super(ctx, env);
        // Answered by Cloudflare itself, without waking the room.
        ctx.setWebSocketAutoResponse(new WebSocketRequestResponsePair('ping', 'pong'));
    }

    async fetch() {
        const open = this.ctx.getWebSockets();
        if (open.length >= MAX_SOCKETS) {
            const since = (ws) => ws.deserializeAttachment()?.since ?? 0;
            open.sort((a, b) => since(a) - since(b))
                .slice(0, open.length - MAX_SOCKETS + 1)
                .forEach((ws) => ws.close(1013, 'Too many connections'));
        }

        const [client, server] = Object.values(new WebSocketPair());
        this.ctx.acceptWebSocket(server);
        server.serializeAttachment({ since: Date.now() });

        return new Response(null, { status: 101, webSocket: client });
    }

    wake() {
        for (const ws of this.ctx.getWebSockets()) {
            try {
                ws.send('changed');
            } catch {
                // Closing already.
            }
        }
    }

    webSocketMessage() {}

    webSocketClose(ws, code) {
        try {
            ws.close(code === 1005 || code === 1006 ? 1000 : code);
        } catch {
            // Closed already.
        }
    }
}

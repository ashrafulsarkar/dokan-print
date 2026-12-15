import customer from '@/routes/customer';

/** The last five orders on this phone (§5.4), kept in localStorage. */
export interface RecentOrder {
    public_id: string;
    token_no: number;
    shop: string;
    status_url: string;
    at: string;
    /** Handed over, cancelled or deleted: no longer listed, but still known as ours. */
    done?: boolean;
}

const KEY = 'dokanprint:orders';

export function recentOrders(): RecentOrder[] {
    try {
        const list = JSON.parse(localStorage.getItem(KEY) ?? '[]');

        return Array.isArray(list) ? list.slice(0, 5) : [];
    } catch {
        return [];
    }
}

export function rememberOrder(order: RecentOrder): void {
    try {
        const list = [
            order,
            ...recentOrders().filter((o) => o.public_id !== order.public_id),
        ].slice(0, 5);
        localStorage.setItem(KEY, JSON.stringify(list));
    } catch {
        /* private mode — ignore */
    }
}

/** Orders the customer still waits for. */
export function openOrders(): RecentOrder[] {
    return recentOrders().filter((o) => !o.done);
}

/** Ask the server which of them are finished meanwhile; returns the ones still open. */
export async function refreshOpenOrders(): Promise<RecentOrder[]> {
    const finished = new Set<string>();

    await Promise.all(
        openOrders().map(async (o) => {
            try {
                const res = await fetch(
                    customer.order.status(o.public_id).url,
                    { headers: { Accept: 'application/json' } },
                );

                if (res.status === 404 || (res.ok && (await res.json()).done)) {
                    finished.add(o.public_id);
                }
            } catch {
                /* offline: keep it until we know */
            }
        }),
    );

    if (finished.size) {
        try {
            localStorage.setItem(
                KEY,
                JSON.stringify(
                    recentOrders().map((o) =>
                        finished.has(o.public_id) ? { ...o, done: true } : o,
                    ),
                ),
            );
        } catch {
            /* private mode — ignore */
        }
    }

    return openOrders();
}

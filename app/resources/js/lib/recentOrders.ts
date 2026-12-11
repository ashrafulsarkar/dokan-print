/** The last five orders on this phone (§5.4), kept in localStorage. */
export interface RecentOrder {
    public_id: string;
    token_no: number;
    shop: string;
    status_url: string;
    at: string;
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

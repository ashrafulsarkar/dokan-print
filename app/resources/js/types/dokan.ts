import type { PhotoParams, PresetRules, Warning } from '@/photo-engine/types';

export type { PresetRules, PhotoParams, Warning };

export interface ShopBrand {
    logo_url: string | null;
    color: string;
    light: string;
    powered_by: boolean;
}

export interface CustomerShop {
    name: string;
    slug: string;
    logo_url: string | null;
    is_open: boolean;
    accepting: boolean;
    closed_reason?: string | null;
    keep_photos_allowed?: boolean;
    welcome_message: string | null;
    telegram_url: string | null;
    brand: ShopBrand;
    sms_available: boolean;
    cv_url: string | null;
    card_url: string | null;
    accept_photos: boolean;
    accept_documents: boolean;
    phone_required: boolean;
    saved_photo_days: number;
    upload_original_photo: boolean;
    default_photo_copies: number;
    default_doc_copies: number;
}

export interface UploadLimits {
    max_bytes: number;
    chunk_bytes: number;
    retention_hours: number;
}

export interface OrderStatusPayload {
    public_id: string;
    token_no: number;
    token_date: string;
    stage: 'sent' | 'printing' | 'ready' | 'problem' | 'cancelled';
    /** Handed over or cancelled. */
    done: boolean;
    problem_message: string | null;
    cancel_reason: string | null;
    total: string | null;
    item_count: number;
    signal_url: string;
    signal_version: number;
    created_at: string;
    kept_photos: {
        count: number;
        pending: boolean;
        default_copies: number;
        expires_at: string | null;
    } | null;
    payment: CustomerPaymentOptions | null;
}

export interface CustomerPaymentOptions {
    paid: boolean;
    amount?: string;
    received?: string | null;
    checkout?: boolean;
    manual?: { number: string; type: 'personal' | 'agent' | 'merchant' } | null;
    pending?: { trx_id: string } | null;
    rejected?: boolean;
}

export interface PrintInfo {
    type: string;
    status: 'queued' | 'claimed' | 'printed' | 'converted' | 'failed';
    attempts: number;
    error: string | null;
}

export interface BoardItem {
    id: number;
    type: 'document' | 'photo_sheet' | 'nid_copy' | 'manual_service';
    original_name: string | null;
    mime: string | null;
    is_word: boolean;
    processing_status:
        | 'pending'
        | 'auto_pending'
        | 'processing'
        | 'ready'
        | 'auto_failed'
        | 'error';
    processing_error: string | null;
    page_count: number | null;
    page_count_unverified: boolean;
    page_range: string | null;
    copies: number;
    color: boolean;
    paper: string;
    duplex: boolean;
    orientation: 'auto' | 'portrait' | 'landscape';
    defaults: string[];
    preset_id: number | null;
    warnings: Warning[];
    photo_params: PhotoParams | null;
    paper_layout: Record<string, unknown> | null;
    unit_price: number;
    line_total: number;
    line_total_display: string;
    can_print: boolean;
    note: string | null;
    done: boolean;
    service_id: number | null;
    combined_into_id: number | null;
    is_derived: boolean;
    is_shared_sheet: boolean;
    from_saved: boolean;
    card_kind: string | null;
    print: PrintInfo | null;
    urls: Record<
        | 'thumb'
        | 'original'
        | 'straightened'
        | 'mask'
        | 'final'
        | 'print'
        | 'digital',
        string | null
    >;
}

export interface BoardOrder {
    id: number;
    /** Changed on this computer without internet; the agent sends it later (decision 100). */
    offline_pending?: boolean;
    public_id: string;
    token_no: number;
    created_at: string;
    customer_name: string | null;
    customer_phone: string | null;
    customer_note: string | null;
    status: string;
    column: 'new' | 'printing' | 'ready' | null;
    problem_message: string | null;
    source: 'web' | 'counter' | 'telegram' | 'whatsapp';
    subtotal: number;
    total: number;
    total_display: string;
    total_overridden: boolean;
    payment_status: 'unpaid' | 'paid' | 'credit';
    part_paid?: { received_display: string; due_display: string } | null;
    credit_customer: {
        id: number;
        name: string;
        phone: string;
        balance_display: string;
        over_limit: boolean;
    } | null;
    keep_photos: boolean;
    counter: { id: number; name: string } | null;
    payment_method: string | null;
    pending_payment: {
        id: number;
        trx_id: string;
        sender_number: string;
        amount_display: string;
    } | null;
    delivered_at: string | null;
    items: BoardItem[];
}

export interface CurrentShopProp {
    id: number;
    name: string;
    slug: string;
    is_open: boolean;
    role: 'owner' | 'staff' | null;
    upload_url: string;
}

export interface ShopServiceOption {
    id: number;
    name: string;
    price: number | null;
    requires_file: boolean;
}

export interface CreditCustomerRow {
    id: number;
    name: string;
    phone: string;
    organization: string | null;
    note: string | null;
    balance: number;
    balance_display: string;
    credit_limit: number | null;
    credit_limit_display: string | null;
    over_limit: boolean;
    owing_since?: string | null;
}

/** Shared `billing` prop (BillingSummary::forShop). */
export type BillingSummaryProp = {
    status: 'trialing' | 'active' | 'grace' | 'expired';
    plan: { slug: string; name: string };
    is_trial: boolean;
    ends_at: string | null;
    grace_ends_at: string | null;
    days_left: number;
    usage: { orders: number; limit: number; percent: number | null };
    features: Record<string, boolean>;
    over: Partial<Record<'devices' | 'staff', { used: number; limit: number }>>;
    banner:
        | 'expired'
        | 'grace'
        | 'usage_full'
        | 'trial_ending'
        | 'renew_soon'
        | 'usage_near'
        | 'over_limit'
        | null;
};

/** How long one payment buys (BillingCycle enum). */
export type BillingCycle = 'monthly' | 'six_months' | 'yearly';

/** A plan as PlanPresenter shows it. Prices in paisa; *_display strings already carry ৳. */
export type PlanCard = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    is_popular: boolean;
    is_visible: boolean;
    trial_days: number;
    monthly: number;
    monthly_display: string;
    yearly: number;
    yearly_display: string;
    yearly_per_month_display: string;
    savings_percent: number;
    six_months: number;
    six_months_display: string;
    six_months_per_month_display: string;
    six_months_savings_percent: number;
    limits: Record<string, number | null>;
    features: Record<string, boolean | string | null>;
};

export type AuditEntry = {
    id: number;
    action: string;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    created_at: string;
    user: { id: number; name: string } | null;
};

/** A shop row in the super admin list (§11.4). */
export type AdminShopRow = {
    id: number;
    name: string;
    slug: string;
    phone: string | null;
    owner: { name: string; email: string } | null;
    plan: string | null;
    plan_id: number | null;
    status: string;
    ends_at: string | null;
    orders_month: number;
    agent_online: boolean;
    suspended: boolean;
    created_at: string;
};

/** Support tickets, as TicketPresenter sends them. */
export type TicketStatus = 'open' | 'answered' | 'closed';

export type TicketRow = {
    id: number;
    subject: string;
    category: 'printing' | 'agent' | 'orders' | 'billing' | 'other';
    status: TicketStatus;
    unread: boolean;
    last_message_at: string;
    /** Only in the super admin's list. */
    shop?: string | null;
};

export type TicketMessage = {
    id: number;
    mine: boolean;
    /** Null when the support team wrote and the shop is reading. */
    author: string | null;
    body: string;
    image_url: string | null;
    at: string;
};

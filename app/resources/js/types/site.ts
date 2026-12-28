/** Props of the public pages (lang/{bn,en}/site.php, filled in on the server). */
export type ContactItem = { text: string; href: string | null };
export type ContactKey =
    | 'phone'
    | 'whatsapp'
    | 'email'
    | 'facebook'
    | 'address'
    | 'hours';

export type SiteShared = {
    meta: {
        title: string;
        description: string;
        canonical: string;
        noindex: boolean;
    };
    nav: Record<string, string>;
    footer: Record<string, string>;
    cta: { title: string; body: string; start: string; pricing: string };
    legal: {
        updated: string;
        date: string;
        contents: string;
        questions: string;
    };
    contact: Partial<Record<ContactKey, ContactItem>>;
    contactLabels: Record<ContactKey, string>;
    contactNone: string;
    legalName: string;
    year: string;
    otherLocale: 'bn' | 'en';
};

export type TitledText = { title: string; body: string };
export type FaqItem = { q: string; a: string };
export type FaqGroup = { title: string; items: FaqItem[] };

export type FeatureSection = {
    id: string;
    title: string;
    body: string;
    points: string[];
};

export type LegalSection = {
    title: string;
    paras?: string[];
    points?: string[];
    paras_after?: string[];
};

export type HomePlan = {
    slug: string;
    name: string;
    price: string;
    orders: string | null;
    devices: string | null;
    popular: boolean;
};

/** A shop in the public directory, its lines already in the visitor's language. */
export type DirectoryShop = {
    name: string;
    slug: string;
    area: string;
    logo_url: string | null;
    address: string | null;
    phone: string | null;
    hours: string | null;
    is_open: boolean;
    featured: boolean;
    distance_text: string | null;
    photo_text: string | null;
    services: string[];
    page_url: string;
    upload_url: string;
    maps_url: string | null;
};
export type DirectoryPlace = {
    slug: string;
    name: string;
    count: number;
    url: string;
};
export type DirectoryArea = DirectoryPlace & { upazilas: DirectoryPlace[] };
export type Crumb = { label: string; url: string };

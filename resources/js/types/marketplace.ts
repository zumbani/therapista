export type ContentRow = Record<string, string>;

/** What an administrator wrote for a page: the sections to show, in order, and their fields. */
export type SiteContent = {
    order: string[];
    text: Record<string, Record<string, string | ContentRow[]>>;
};

/** How much the formatting editor offers. */
export type EditorTools = 'basic' | 'article' | 'page';

export type ContentFieldDefinition = {
    label: string;
    type: 'text' | 'area' | 'markdown' | 'image' | 'link';
    help?: string;
    optional?: boolean;
    plain?: boolean;
};
export type ContentListDefinition = {
    label: string;
    type: 'list';
    item: string;
    fields: Record<string, ContentFieldDefinition>;
};
export type ContentSection = {
    label: string;
    help?: string;
    fixed?: boolean;
    fields: Record<string, ContentFieldDefinition | ContentListDefinition>;
};

export type MediaItem = {
    id: number;
    kind: 'image' | 'video' | 'document';
    path: string;
    url: string;
    name: string;
    alt: string | null;
    width: number | null;
    height: number | null;
    type: string;
    size: string;
    captions: boolean;
    date: string | null;
};

export type Version = {
    id: number;
    when: string;
    who: string;
    current: boolean;
};

export type Option = {
    value: string | number;
    label: string;
    group?: string | null;
    description?: string | null;
    keywords?: string;
};

export type SchemeOption = Option & { plans: Option[] };

export type Seo = {
    title: string;
    description: string;
    canonical: string;
    index: boolean;
    image: string;
    image_alt: string;
    article: {
        published: string | null;
        modified: string | null;
        section: string | null;
        author: string;
    } | null;
    breadcrumbs: { name: string; url: string }[];
    schema: string[];
};

export type Mode = 'online' | 'in_person';

export type TherapistCard = {
    id: number;
    slug: string;
    name: string;
    title: string | null;
    photo: string | null;
    intro: string | null;
    verified: boolean;
    discipline: string | null;
    specialisations: string[];
    more_specialisations: number;
    location: string | null;
    other_locations: number;
    online: boolean;
    in_person: boolean;
    fee_from: string | null;
    fee_varies: boolean;
    medical_aid: {
        acceptance: 'yes' | 'no' | 'selected';
        schemes: string[];
        more: number;
        match: { scheme: string; plans: string; note: string | null } | null;
    };
    client_status: 'accepting' | 'limited' | 'not_accepting';
    can_book: boolean;
    next_available: string | null;
};

export type Service = {
    id: number;
    name: string;
    description: string | null;
    accepts_medical_aid: boolean;
    accepts_new_clients: boolean;
    is_bookable: boolean;
    populations: string[];
    modes: {
        mode: Mode;
        fee: string;
        fee_cents: number;
        duration: number;
        channels: Option[];
    }[];
    location_ids: number[];
};

export type PracticeLocation = {
    id: number;
    name: string;
    premises: string;
    area: string;
    city: string;
    province: string;
    address: string | null;
    directions: string | null;
    telephone: string | null;
    map_query: string;
    parking: boolean;
    wheelchair: boolean;
    public_transport: boolean;
    accessibility_notes: string | null;
};

export type Scheme = {
    name: string;
    slug: string;
    plan_scope: 'all' | 'selected' | 'unconfirmed';
    plans: string[];
    billing: string[];
    requirements: string[];
    covered_mode: string | null;
    restrictions: string | null;
    conditions: string | null;
};

export type TherapistProfile = TherapistCard & {
    cover: string | null;
    disciplines: {
        name: string;
        plural_name: string;
        slug: string;
        group: string;
    }[];
    biography: string | null;
    philosophy: string | null;
    approach: string | null;
    online_details: string | null;
    payment_arrangements: string | null;
    years_experience: number | null;
    website: string | null;
    has_telephone: boolean;
    has_whatsapp: boolean;
    verified_on: string | null;
    qualifications: {
        type: string;
        name: string;
        institution: string | null;
        year: number | null;
    }[];
    registrations: {
        authority: string;
        abbreviation: string;
        category: string | null;
        number: string;
        register_url: string | null;
        verified: boolean;
    }[];
    memberships: { organisation: string; since_year: number | null }[];
    specialisation_groups: {
        name: string;
        items: { name: string; slug: string; primary: boolean }[];
    }[];
    services: Service[];
    locations: PracticeLocation[];
    languages: string[];
    populations: { name: string; age_range: string | null; kind: string }[];
    medical_schemes: Scheme[];
    medical_aid_updated: string | null;
    social_links: { platform: string; url: string }[];
    policies: {
        cancel_notice_hours: number;
        reschedule_notice_hours: number;
        text: string | null;
        instant: boolean;
    } | null;
    waiting_list: boolean;
};

export type Challenge = { started: string; site_key: string | null };

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
};

export type BookingSummary = {
    reference: string;
    status: string;
    status_label: string;
    service: string;
    duration: number;
    fee: string;
    mode: Mode;
    mode_label: string;
    channel: string | null;
    date: string;
    date_label: string;
    time: string;
    end_time: string;
    area: string | null;
    is_upcoming: boolean;
};

export type ClientBooking = BookingSummary & {
    therapist: {
        name: string;
        title: string | null;
        photo: string | null;
        slug: string | null;
    };
    location_name: string | null;
    address: string | null;
    directions: string | null;
    online_instructions: string | null;
    payment_arrangements: string | null;
    can_cancel: boolean;
    can_reschedule: boolean;
    cancel_notice_hours: number;
    reschedule_notice_hours: number;
    manage_url: string;
    proposed: { label: string; reason: string | null } | null;
};

export type TherapistBooking = BookingSummary & {
    client: string;
    location_name: string | null;
    email?: string;
    phone?: string;
    message?: string | null;
    /** The client's words are left out for an administrator. */
    hidden?: boolean;
    slug?: string;
    service_id?: number | null;
    location_id?: number | null;
    has_started?: boolean;
    cancellation_reason?: string | null;
    proposed?: { label: string; reason: string | null } | null;
    created?: string;
    history?: {
        label: string;
        actor: string;
        note: string | null;
        at: string;
    }[];
};

export type ArticleCard = {
    title: string;
    slug: string;
    excerpt: string;
    category: string | null;
    author: string;
    image: string | null;
    date: string;
    minutes: number;
};

export type Setup = {
    steps: {
        key: string;
        label: string;
        href: string;
        done: boolean;
        missing: string | null;
    }[];
    submitted: boolean;
    percent: number;
};

export type PlanComparison = {
    plans: {
        key: string;
        name: string;
        tagline: string | null;
        trial_days: number;
        rank: number;
        monthly: string;
        annual: string;
        annual_saving: string;
    }[];
    features: {
        name: string;
        description: string | null;
        values: Record<string, boolean | string>;
    }[];
};

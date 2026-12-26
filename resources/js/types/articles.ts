import type { MediaItem, Option } from '@/types/marketplace';

/** An article in a list of the Knowledge Hub. */
export type KnowledgeCard = {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    category: { name: string; slug: string } | null;
    topic: string | null;
    image: {
        src: string;
        srcset: string | null;
        alt: string;
        width: number | null;
        height: number | null;
    } | null;
    author: {
        name: string;
        title: string | null;
        photo: string | null;
        slug: string | null;
    };
    date: string | null;
    minutes: number;
};

export type KnowledgeArticle = KnowledgeCard & {
    html: string;
    contents: { id: string; text: string }[];
    subtitle: string | null;
    subcategory: { name: string; slug: string } | null;
    caption: string | null;
    updated: string | null;
    tags: { name: string; slug: string }[];
    references: {
        title: string;
        author: string | null;
        publication: string | null;
        published_on: string | null;
        notes: string | null;
        doi: string | null;
        url: string | null;
    }[];
    suggested_reading: { title: string; url: string }[];
    specialisations: { name: string; slug: string }[];
    services: { id: number; name: string; bookable: boolean }[];
    ai_note: string | null;
    url: string;
};

export type ArticleAuthor = {
    name: string;
    title: string | null;
    photo: string | null;
    verified: boolean;
    credentials: { authority: string; abbreviation: string; number: string }[];
    specialities: string[];
    city: string | null;
    province: string | null;
    bio: string;
    slug: string;
    is_listed: boolean;
    can_book: boolean;
    recognitions: string[];
};

export type Contributor = {
    name: string;
    title: string | null;
    photo: string | null;
    slug: string;
    articles: number;
    recognitions: string[];
};

export type HubCategory = {
    name: string;
    slug: string;
    icon: string | null;
    image: string | null;
    description: string;
    count: number;
};

// The desk ---------------------------------------------------------------------

export type ArticlePicture = MediaItem & {
    caption: string | null;
    credit: string | null;
};

export type ArticleSource = {
    key: string;
    title: string;
    author: string | null;
    publication: string | null;
    published_on: string | null;
    doi: string | null;
    url: string | null;
    notes: string | null;
};

/** Everything an author can change about an article. */
export type ArticleDocument = {
    title: string;
    subtitle: string | null;
    excerpt: string | null;
    content: string;
    slug: string | null;
    category_id: number | null;
    subcategory_id: number | null;
    tags: string[];
    featured_image: string | null;
    image_caption: string | null;
    service_ids: number[];
    specialisation_ids: number[];
    suggested_reading: { title: string; url: string }[];
    references: ArticleSource[];
    seo_title: string | null;
    seo_description: string | null;
    ai_use: string;
};

export type ArticleRow = {
    id: number;
    title: string;
    slug: string | null;
    category: string | null;
    status: string;
    status_label: string;
    changes: { status: string; label: string } | null;
    created: string | null;
    updated: string | null;
    submitted: string | null;
    published: string | null;
    scheduled: string | null;
    views: number;
};

export type ArticleVersion = {
    id: number;
    number: number;
    kind: string;
    who: string;
    when: string;
};

export type ArticleFeedback = {
    id: number;
    status: string;
    label: string;
    comments: string;
    who: string;
    when: string;
};

/** What the editing screen gets, for the author and for our editors. */
export type ArticleDesk = {
    article: ArticleRow & {
        version: number;
        document: ArticleDocument;
        is_update: boolean;
        live_url: string | null;
        preferred_publish_at: string | null;
    };
    picture: ArticlePicture | null;
    author: { name: string; title: string | null; photo: string | null };
    options: {
        categories: (Option & { children: Option[] })[];
        services: Option[];
        specialisations: Option[];
    };
    versions: ArticleVersion[];
    feedback: ArticleFeedback[];
    missing: Record<string, string>;
    warnings: string[];
};

export type ArticleFigures = {
    views: number;
    visitors: number;
    shares: number;
    bookmarks: number;
    helpful: number;
    not_helpful: number;
    profile_clicks: number;
    booking_clicks: number;
    service_clicks: number;
    enquiries: number;
    bookings: number;
    average_time: string | null;
};

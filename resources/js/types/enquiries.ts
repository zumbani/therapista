export type EnquiryRow = {
    uuid: string;
    name: string;
    photo: string | null;
    preview: string | null;
    /** Messages in the conversation, with the first one. */
    count: number;
    time: string;
    is_unread: boolean;
    /** The latest message is from whoever is looking. */
    is_mine: boolean;
    status?: string;
    status_label?: string;
};

export type EnquiryMessage = {
    id: number;
    from_client: boolean;
    body: string;
    at: string;
    /** How far the email with a therapist's reply got. */
    email: 'sending' | 'sent' | 'failed' | null;
};

export type EnquiryConversation = {
    uuid: string;
    therapist: string;
    client: string;
    profile_url: string | null;
    can_reply: boolean;
    messages: EnquiryMessage[];
};

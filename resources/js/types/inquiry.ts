export type InquiryKindOption = {
    value: string;
    label: string;
};

export type InquiryListItem = {
    id: string;
    type: string;
    type_label: string;
    topic: string | null;
    topic_label: string | null;
    name: string;
    email: string;
    subject: string | null;
    message: string;
    seen: boolean;
    answered: boolean;
    locale: string;
    created_at: string | null;
    user_id: number | null;
    priority: boolean;
    sla_due_at: string | null;
    sla_breached: boolean;
};

export type InquiryDetails = InquiryListItem & {
    phone: string | null;
    meta: Record<string, unknown> | null;
    ip: string | null;
};

export type InquiryFilters = {
    search: string;
    status: string;
    kind: string;
    per_page: number;
};

export type InquiryRouteHelpers = {
    index: (
        locale: string,
        options?: { query?: Record<string, string | number | undefined> },
    ) => { url: string };
    show: (args: { locale: string; inquiry: number }) => { url: string };
    seen: (args: { locale: string; inquiry: number }) => { url: string };
    /** Only the "Berichten" inbox has an answered status. */
    answered?: (args: { locale: string; inquiry: number }) => { url: string };
    destroy: (args: { locale: string; inquiry: number }) => { url: string };
};

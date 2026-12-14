export type StoryField = {
    key: string;
    label: string;
    long?: boolean;
    translated?: boolean;
};

export type StorySectionFields = {
    key: string;
    title: string;
    visible: string;
    fields: StoryField[];
};

export const STORY_SECTIONS: StorySectionFields[] = [
    {
        key: 'hero',
        title: 'Hero',
        visible: 'hero_visible',
        fields: [
            { key: 'hero_eyebrow', label: 'Eyebrow' },
            { key: 'hero_title', label: 'Title' },
            { key: 'hero_title_accent', label: 'Gold accent' },
            { key: 'hero_body', label: 'Text', long: true },
        ],
    },
    {
        key: 'city',
        title: 'The city',
        visible: 'city_visible',
        fields: [
            { key: 'city_eyebrow', label: 'Eyebrow' },
            { key: 'city_title', label: 'Title' },
            { key: 'city_body_one', label: 'First paragraph', long: true },
            { key: 'city_body_two', label: 'Second paragraph', long: true },
            { key: 'city_closer', label: 'Closing line', long: true },
        ],
    },
    {
        key: 'ritual',
        title: 'The ritual',
        visible: 'ritual_visible',
        fields: [
            { key: 'ritual_eyebrow', label: 'Eyebrow' },
            { key: 'ritual_title', label: 'Title' },
            { key: 'ritual_step_1_title', label: 'Step 01 title' },
            { key: 'ritual_step_1_body', label: 'Step 01 text', long: true },
            { key: 'ritual_step_2_title', label: 'Step 02 title' },
            { key: 'ritual_step_2_body', label: 'Step 02 text', long: true },
            { key: 'ritual_step_3_title', label: 'Step 03 title' },
            { key: 'ritual_step_3_body', label: 'Step 03 text', long: true },
            { key: 'ritual_step_4_title', label: 'Step 04 title' },
            { key: 'ritual_step_4_body', label: 'Step 04 text', long: true },
            { key: 'ritual_footer', label: 'Text below', long: true },
        ],
    },
    {
        key: 'origins',
        title: 'How it began',
        visible: 'origins_visible',
        fields: [
            { key: 'origins_eyebrow', label: 'Eyebrow' },
            { key: 'origins_lead', label: 'Lead-in', long: true },
            { key: 'origins_title', label: 'Title' },
            { key: 'origins_body', label: 'Text', long: true },
            { key: 'origins_italic', label: 'Italic line', long: true },
            { key: 'origins_close', label: 'Closing', long: true },
        ],
    },
    {
        key: 'name',
        title: 'The name',
        visible: 'name_visible',
        fields: [
            { key: 'name_eyebrow', label: 'Eyebrow' },
            { key: 'name_title', label: 'Name', translated: false },
            { key: 'name_pronunciation', label: 'Pronunciation', translated: false },
            { key: 'name_body', label: 'Text', long: true },
        ],
    },
    {
        key: 'make',
        title: 'What we make',
        visible: 'make_visible',
        fields: [
            { key: 'make_eyebrow', label: 'Eyebrow' },
            { key: 'make_title', label: 'Product name', translated: false },
            { key: 'make_body_one', label: 'First paragraph', long: true },
            { key: 'make_body_two', label: 'Second paragraph', long: true },
            { key: 'make_button_label', label: 'Button' },
            { key: 'make_caption_one', label: 'Caption 1' },
            { key: 'make_caption_two', label: 'Caption 2' },
            { key: 'make_caption_three', label: 'Caption 3' },
        ],
    },
    {
        key: 'quote',
        title: 'Quote',
        visible: 'quote_visible',
        fields: [{ key: 'quote_line', label: 'Quote', long: true }],
    },
    {
        key: 'founder',
        title: 'The founder',
        visible: 'founder_visible',
        fields: [
            { key: 'founder_eyebrow', label: 'Eyebrow' },
            { key: 'founder_name', label: 'Name', translated: false },
            { key: 'founder_role', label: 'Role' },
            { key: 'founder_paragraph_one', label: 'Paragraph 1', long: true },
            { key: 'founder_paragraph_two', label: 'Paragraph 2', long: true },
            { key: 'founder_paragraph_three', label: 'Paragraph 3', long: true },
            { key: 'founder_paragraph_four', label: 'Paragraph 4', long: true },
            { key: 'founder_paragraph_five', label: 'Paragraph 5', long: true },
            { key: 'founder_paragraph_six', label: 'Paragraph 6', long: true },
            { key: 'founder_signature', label: 'Signature', translated: false },
        ],
    },
    {
        key: 'closing',
        title: 'Closing',
        visible: 'closing_visible',
        fields: [
            { key: 'closing_line', label: 'Closing line', long: true },
            { key: 'closing_place', label: 'Place and year' },
        ],
    },
];

export const STORY_TRANSLATED_FIELDS = STORY_SECTIONS.flatMap((section) =>
    section.fields.filter((field) => field.translated !== false),
);

export type StoryImageSlot = {
    slot: string;
    section: string;
    label: string;
};

export const STORY_IMAGES: StoryImageSlot[] = [
    { slot: 'hero', section: 'hero', label: 'Photo' },
    { slot: 'city', section: 'city', label: 'Photo' },
    { slot: 'name', section: 'name', label: 'Photo' },
    { slot: 'make_one', section: 'make', label: 'Photo 1' },
    { slot: 'make_two', section: 'make', label: 'Photo 2' },
    { slot: 'make_three', section: 'make', label: 'Photo 3' },
    { slot: 'founder', section: 'founder', label: 'Photo' },
];

<?php

namespace App\Models;

use App\Models\Concerns\TranslatesWithDeepL;
use Illuminate\Database\Eloquent\Model;

class HomeContent extends Model
{
    use TranslatesWithDeepL;

    /**
     * @var list<string>
     */
    public const VISIBLE_COLUMNS = [
        'marquee_visible',
        'intro_visible',
        'story_visible',
        'antwerp_visible',
        'product_visible',
        'register_visible',
        'unboxing_visible',
        'circle_visible',
        'content_grid_visible',
        'manifesto_visible',
        'newsletter_visible',
    ];

    /**
     * Uploaded photographs. Empty means the storefront keeps its brand fallback.
     *
     * @var list<string>
     */
    public const IMAGE_COLUMNS = [
        'story_panel_image_path',
        'antwerp_image_path',
    ];

    /**
     * Form slot name to the column that stores the upload.
     *
     * @var array<string, string>
     */
    public const IMAGE_SLOTS = [
        'story_panel' => 'story_panel_image_path',
        'antwerp' => 'antwerp_image_path',
    ];

    /**
     * Brand lines and the manifesto stay the same spelling in every locale.
     *
     * @var list<string>
     */
    public const UNTRANSLATED_COLUMNS = [
        'marquee_item_2',
        'marquee_item_3',
        'marquee_item_4',
        'marquee_item_5',
        'story_panel_brand',
        'story_panel_tagline',
        'antwerp_stat_1_line1',
        'antwerp_stat_2_line2',
        'unboxing_step_3_title',
        'unboxing_step_4_title',
        'unboxing_step_5_title',
        'unboxing_step_6_title',
        'circle_title_brand',
        'content_card_2_eye',
        'content_card_3_eye',
        'newsletter_title_line2',
        'manifesto_line',
        'product_cover_brand',
    ];

    /**
     * Copy edited manually per locale (NL on the row; EN/FR in translations).
     * DeepL is not used for home content.
     *
     * @var list<string>
     */
    public const LOCALIZED_COLUMNS = [
        'marquee_item_1',
        'marquee_item_6',
        'marquee_item_7',
        'marquee_item_8',
        'intro_eyebrow',
        'intro_quote',
        'story_eyebrow',
        'story_title',
        'story_body',
        'story_cta_label',
        'story_panel_location',
        'story_value_1_title',
        'story_value_1_desc',
        'story_value_2_title',
        'story_value_2_desc',
        'story_value_3_title',
        'story_value_3_desc',
        'story_value_4_title',
        'story_value_4_desc',
        'antwerp_eyebrow',
        'antwerp_title',
        'antwerp_body',
        'antwerp_stat_1_line2',
        'antwerp_stat_2_line1',
        'antwerp_stat_3_line1',
        'antwerp_image_alt',
        'antwerp_image_caption',
        'register_eyebrow',
        'register_title',
        'register_body',
        'register_cta_label',
        'register_counter_label',
        'unboxing_eyebrow',
        'unboxing_title_line1',
        'unboxing_title_line2',
        'unboxing_body',
        'unboxing_cta_label',
        'unboxing_step_1_title',
        'unboxing_step_1_desc',
        'unboxing_step_2_title',
        'unboxing_step_2_desc',
        'unboxing_step_3_desc',
        'unboxing_step_4_desc',
        'unboxing_step_5_desc',
        'unboxing_step_6_desc',
        'circle_eyebrow',
        'circle_title_prefix',
        'circle_body',
        'circle_benefit_1_title',
        'circle_benefit_1_desc',
        'circle_benefit_2_title',
        'circle_benefit_2_desc',
        'circle_benefit_3_title',
        'circle_benefit_3_desc',
        'circle_benefit_4_title',
        'circle_benefit_4_desc',
        'circle_benefit_5_title',
        'circle_benefit_5_desc',
        'circle_benefit_6_title',
        'circle_benefit_6_desc',
        'circle_cta_label',
        'content_card_1_eye',
        'content_card_1_title',
        'content_card_1_link',
        'content_card_2_title',
        'content_card_2_desc',
        'content_card_2_link',
        'content_card_3_title',
        'content_card_3_desc',
        'content_card_3_link',
        'content_card_4_eye',
        'content_card_4_title',
        'content_card_4_desc',
        'content_card_4_link',
        'newsletter_eyebrow',
        'newsletter_title_line1',
        'newsletter_body',
        'product_eyebrow',
        'product_title_line1',
        'product_title_line2',
        'product_title_line3',
        'product_fallback_intro',
        'product_cta_label',
        'product_cover_location',
        'product_status_available',
        'product_status_coming_soon',
        'product_status_sold_out',
        'product_pieces_line1',
        'product_pieces_line2',
        'product_numbered_line1',
        'product_numbered_line2',
        'product_feature_1',
        'product_feature_2',
        'product_feature_3',
        'product_feature_4',
        'product_feature_5',
        'product_feature_6',
        'product_fallback_name',
    ];

    /**
     * @var list<string>
     */
    public const TRANSLATION_COLUMNS = self::LOCALIZED_COLUMNS;

    /**
     * @var list<string>
     */
    protected array $translatable = self::LOCALIZED_COLUMNS;

    /**
     * @var list<string>
     */
    protected array $translationExcept = [
        ...self::VISIBLE_COLUMNS,
        ...self::UNTRANSLATED_COLUMNS,
        ...self::IMAGE_COLUMNS,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        ...self::VISIBLE_COLUMNS,
        ...self::UNTRANSLATED_COLUMNS,
        ...self::LOCALIZED_COLUMNS,
        ...self::IMAGE_COLUMNS,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        $casts = [];

        foreach (self::VISIBLE_COLUMNS as $column) {
            $casts[$column] = 'boolean';
        }

        return $casts;
    }

    public static function current(): self
    {
        $existing = static::query()->first();

        if ($existing !== null) {
            return $existing;
        }

        return static::query()->create(static::defaults());
    }

    /**
     * Home content copy is written by hand in NL / EN / FR. Never queue DeepL.
     */
    public function dispatchDeepLTranslation(?array $onlyLocales = null, ?array $onlyColumns = null, bool $force = false): void
    {
        //
    }

    /**
     * Character limits for admin validation.
     */
    public static function maxLength(string $column): int
    {
        return match (true) {
            str_ends_with($column, '_body'),
            str_ends_with($column, '_quote'),
            str_ends_with($column, '_desc') => 2000,
            str_ends_with($column, '_title'),
            str_ends_with($column, '_line1'),
            str_ends_with($column, '_line2') => 255,
            default => 500,
        };
    }

    /**
     * Default Dutch source copy plus shared brand lines. EN/FR live in translations.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'marquee_visible' => true,
            'intro_visible' => true,
            'story_visible' => true,
            'story_panel_image_path' => null,
            'antwerp_visible' => true,
            'antwerp_image_path' => null,
            'product_visible' => true,
            'register_visible' => true,
            'unboxing_visible' => true,
            'circle_visible' => true,
            'content_grid_visible' => true,
            'manifesto_visible' => true,
            'newsletter_visible' => true,

            'marquee_item_1' => 'Gebouwd voor generaties',
            'marquee_item_2' => 'Maison Anversa',
            'marquee_item_3' => 'European Heritage Sports and Lifestyle House',
            'marquee_item_4' => 'Heritage Nº 001',
            'marquee_item_5' => 'Founding Edition',
            'marquee_item_6' => 'Antwerpen, België',
            'marquee_item_7' => '100 stuks',
            'marquee_item_8' => 'Elk genummerd',

            'intro_eyebrow' => 'Waarom we bestaan',
            'intro_quote' => 'Stijl stopt niet waar sport begint.',

            'story_eyebrow' => 'Ons verhaal',
            'story_title' => 'Alles begint bij een koffie.',
            'story_body' => 'Koffie. Stijl. De stad. En dan de baan. Maison Anversa ontstond niet uit een businessplan, maar uit een liefde voor koffie, mode, geschiedenis en sport. Eén huis waarin sport, stijl, cultuur en vakmanschap samenkomen.',
            'story_cta_label' => 'Lees ons verhaal →',
            'story_panel_brand' => 'Maison Anversa',
            'story_panel_tagline' => 'European Heritage Sports and Lifestyle House',
            'story_panel_location' => 'Antwerpen · België · Sinds 2026',
            'story_value_1_title' => 'Europees Erfgoed',
            'story_value_1_desc' => 'Geïnspireerd door eeuwen Europese cultuur en klassieke waarden.',
            'story_value_2_title' => 'Vakmanschap',
            'story_value_2_desc' => 'De meest verfijnde materialen. Minutieuze aandacht voor elk detail.',
            'story_value_3_title' => 'Gemeenschap',
            'story_value_3_desc' => 'Mensen samenbrengen die dezelfde waarden delen.',
            'story_value_4_title' => 'Gebouwd om te Blijven',
            'story_value_4_desc' => 'Producten en ervaringen die de tand des tijds doorstaan.',

            'antwerp_eyebrow' => 'Geworteld in Antwerpen',
            'antwerp_title' => 'Een stad die altijd naar buiten keek.',
            'antwerp_body' => 'Elke dag begint hier op dezelfde manier: een koffie terwijl de stad wakker wordt. Antwerpen is een havenstad waar handel, cultuur, mode en ideeën samenkomen. Historisch zonder stil te staan. Anversa is de Italiaanse naam voor Antwerpen: een huis met wortels in deze stad en een blik op Europa.',
            'antwerp_stat_1_line1' => 'Founding',
            'antwerp_stat_1_line2' => 'in Antwerpen',
            'antwerp_stat_2_line1' => 'Stuks',
            'antwerp_stat_2_line2' => 'Founding Edition',
            'antwerp_stat_3_line1' => 'Stad die ons draagt',
            'antwerp_image_alt' => 'Antwerpen bij gouden uur',
            'antwerp_image_caption' => 'Antwerpen · België · Sinds 2026',

            'product_eyebrow' => 'Maison Anversa — Founding Edition',
            'product_title_line1' => 'De eerste.',
            'product_title_line2' => 'Het origineel.',
            'product_title_line3' => 'Van jou.',
            'product_fallback_intro' => 'De Founding Edition is beperkt tot 100 genummerde stuks en wordt nooit opnieuw gemaakt.',
            'product_cta_label' => 'Ontdek het racket →',
            'product_cover_brand' => 'Maison Anversa',
            'product_cover_location' => 'Antwerpen · België',
            'product_status_available' => 'Beschikbaar',
            'product_status_coming_soon' => 'Binnenkort',
            'product_status_sold_out' => 'Uitverkocht',
            'product_pieces_line1' => 'Stuks — niet meer',
            'product_pieces_line2' => 'Europa',
            'product_numbered_line1' => 'Elk stuk afzonderlijk',
            'product_numbered_line2' => 'genummerd',
            'product_feature_1' => 'Carbon frame',
            'product_feature_2' => 'Slagvlak in titanium',
            'product_feature_3' => 'Echt lederen greep',
            'product_feature_4' => 'Heritage Certificate + Passport',
            'product_feature_5' => 'Founding Circle uitnodiging',
            'product_feature_6' => 'Premium verpakking',
            'product_fallback_name' => 'Heritage Nº 001',

            'register_eyebrow' => 'Het Founding Circle Register',
            'register_title' => 'Honderd plaatsen. Eén eerste hoofdstuk.',
            'register_body' => 'Elk lid van de Founding Circle wordt ingeschreven in het officiële register van het Huis, onder het nummer dat het zelf koos. Zodra alle honderd plaatsen ingenomen zijn, sluit het eerste hoofdstuk voorgoed.',
            'register_cta_label' => 'Bekijk het register',
            'register_counter_label' => 'Plaatsen ingenomen',

            'unboxing_eyebrow' => 'De Heritage Experience',
            'unboxing_title_line1' => 'Meer dan',
            'unboxing_title_line2' => 'een racket.',
            'unboxing_body' => 'Elk pakket van Heritage Nº 001 is een volledige ervaring. Elk element is bewust gekozen. De volgorde is nooit toevallig.',
            'unboxing_cta_label' => 'Ontdek de volledige ervaring →',
            'unboxing_step_1_title' => 'Welkomstkaart',
            'unboxing_step_1_desc' => 'Het eerste dat je ziet. Persoonlijk, warm, handgetekend.',
            'unboxing_step_2_title' => 'Oprichtersbrief',
            'unboxing_step_2_desc' => 'Het verhaal van Maison Anversa. Geschreven door de oprichter.',
            'unboxing_step_3_title' => 'Heritage Passport',
            'unboxing_step_3_desc' => 'Lederen omslag. Jouw plek in het verhaal.',
            'unboxing_step_4_title' => 'Heritage Certificate',
            'unboxing_step_4_desc' => 'Oprichterzegel. Handtekening. Jouw editienummer.',
            'unboxing_step_5_title' => 'Founding Circle',
            'unboxing_step_5_desc' => 'Uitnodiging voor de eerste 100 van Maison Anversa.',
            'unboxing_step_6_title' => 'Heritage Nº 001',
            'unboxing_step_6_desc' => 'In een premium canvas stofzak. Als laatste. Zoals het hoort.',

            'circle_eyebrow' => 'De eerste 100',
            'circle_title_prefix' => 'De',
            'circle_title_brand' => 'Founding Circle',
            'circle_body' => 'Niet de eerste 100 klanten. De eerste 100 mensen die erin geloofden voordat iedereen het wist.',
            'circle_benefit_1_title' => 'Vroege Toegang',
            'circle_benefit_1_desc' => 'Als eerste toegang tot alle toekomstige releases — minimaal 48u voor het grote publiek.',
            'circle_benefit_2_title' => 'Exclusieve evenementen',
            'circle_benefit_2_desc' => 'Persoonlijke uitnodigingen voor Maison Anversa events en productpresentaties.',
            'circle_benefit_3_title' => 'Behind the Scenes',
            'circle_benefit_3_desc' => 'Persoonlijke updates van de oprichter over het merk en de producten.',
            'circle_benefit_4_title' => 'Naamregistratie',
            'circle_benefit_4_desc' => 'Jouw naam in het officiële Founding Circle register — permanent deel van het merkarchief.',
            'circle_benefit_5_title' => 'Uniek Nummer',
            'circle_benefit_5_desc' => 'Jouw editienummer (001–100) op racket, certificaat en paspoort. Voor altijd.',
            'circle_benefit_6_title' => 'Prioriteit Support',
            'circle_benefit_6_desc' => 'Persoonlijk antwoord van de oprichter.',
            'circle_cta_label' => 'Meer over de Founding Circle →',

            'content_card_1_eye' => 'Het Manifesto',
            'content_card_1_title' => 'Onze overtuigingen. Onze belofte. Onze richting.',
            'content_card_1_link' => 'Lees het Manifesto →',
            'content_card_2_eye' => 'Journal',
            'content_card_2_title' => 'Verhalen over sport, cultuur, design en het leven.',
            'content_card_2_desc' => 'Het Journal van Maison Anversa — verhalen die de wereld verklaren vanuit onze visie op erfgoed.',
            'content_card_2_link' => 'Ontdek het Journal →',
            'content_card_3_eye' => 'Club Corner',
            'content_card_3_title' => 'Maison Anversa in jouw padelclub.',
            'content_card_3_desc' => 'Een fysieke aanwezigheid in geselecteerde padelclubs — product, verhaal en community op één plek.',
            'content_card_3_link' => 'Ontdek Club Corner →',
            'content_card_4_eye' => 'De oprichter',
            'content_card_4_title' => 'De visie. Het verhaal. De missie.',
            'content_card_4_desc' => 'Een huis gebouwd vanuit overtuiging, stap voor stap.',
            'content_card_4_link' => 'Lees ons verhaal →',

            'manifesto_line' => 'Every legacy begins with a first chapter.',

            'newsletter_eyebrow' => 'De Heritage Letter',
            'newsletter_title_line1' => 'Word lid van de',
            'newsletter_title_line2' => 'Heritage Letter',
            'newsletter_body' => 'Ontvang als eerste verhalen, nieuws en exclusieve uitnodigingen van Maison Anversa.',
        ];
    }

    /**
     * Hand-curated EN / FR values for LOCALIZED_COLUMNS.
     *
     * @return array<string, string>
     */
    public static function localeDefaults(string $locale): array
    {
        return match ($locale) {
            'en' => [
                'marquee_item_1' => 'Built for generations',
                'marquee_item_6' => 'Antwerp, Belgium',
                'marquee_item_7' => '100 pieces',
                'marquee_item_8' => 'Each one numbered',
                'intro_eyebrow' => 'Why we exist',
                'intro_quote' => "Style doesn't stop where sport begins.",
                'story_eyebrow' => 'Our story',
                'story_title' => 'Everything begins with a coffee.',
                'story_body' => 'Coffee. Style. The city. And then the court. Maison Anversa did not start from a business plan, but from a love of coffee, fashion, history and sport. One house where sport, style, culture and craftsmanship come together.',
                'story_cta_label' => 'Read our story →',
                'story_panel_location' => 'Antwerp · Belgium · Est. 2026',
                'story_value_1_title' => 'European Heritage',
                'story_value_1_desc' => 'Inspired by centuries of European culture and classical values.',
                'story_value_2_title' => 'Craftsmanship',
                'story_value_2_desc' => 'The finest materials. Meticulous attention to every detail.',
                'story_value_3_title' => 'Community spirit',
                'story_value_3_desc' => 'Bringing together people who share the same values.',
                'story_value_4_title' => 'Built to Last',
                'story_value_4_desc' => 'Products and experiences that stand the test of time.',
                'antwerp_eyebrow' => 'Rooted in Antwerp',
                'antwerp_title' => 'A city that always looked outward.',
                'antwerp_body' => 'Every day here begins the same way: a coffee while the city wakes up. Antwerp is a port city where trade, culture, fashion and ideas meet. Historic without standing still. Anversa is the Italian name for Antwerp: a house rooted in this city, looking out over Europe.',
                'antwerp_stat_1_line2' => 'in Antwerp',
                'antwerp_stat_2_line1' => 'Pieces',
                'antwerp_stat_3_line1' => 'City that carries us',
                'antwerp_image_alt' => 'Antwerp at golden hour',
                'antwerp_image_caption' => 'Antwerp · Belgium · Est. 2026',
                'product_eyebrow' => 'Maison Anversa — Founding Edition',
                'product_title_line1' => 'The First.',
                'product_title_line2' => 'The Original.',
                'product_title_line3' => 'Yours.',
                'product_fallback_intro' => 'The Founding Edition is limited to 100 numbered pieces and will never be made again.',
                'product_cta_label' => 'Discover the Racket →',
                'product_cover_location' => 'Antwerp · Belgium',
                'product_status_available' => 'Available',
                'product_status_coming_soon' => 'Coming soon',
                'product_status_sold_out' => 'Sold out',
                'product_pieces_line1' => 'Pieces Only',
                'product_pieces_line2' => 'Europe',
                'product_numbered_line1' => 'Each piece individually',
                'product_numbered_line2' => 'numbered',
                'product_feature_1' => 'Carbon frame',
                'product_feature_2' => 'Titanium face',
                'product_feature_3' => 'Genuine leather grip',
                'product_feature_4' => 'Heritage Certificate + Passport',
                'product_feature_5' => 'Founding Circle invitation',
                'product_feature_6' => 'Premium packaging',
                'product_fallback_name' => 'Heritage Nº 001',
                'register_eyebrow' => 'The Founding Circle Register',
                'register_title' => 'One hundred places. One first chapter.',
                'register_body' => 'Every member of the Founding Circle is inscribed in the official register of the House, under the number they chose. Once all one hundred places are taken, the first chapter closes for good.',
                'register_cta_label' => 'View the Register',
                'register_counter_label' => 'Places taken',
                'unboxing_eyebrow' => 'The Heritage Experience',
                'unboxing_title_line1' => 'More than',
                'unboxing_title_line2' => 'a Racket.',
                'unboxing_body' => 'Each Heritage Nº 001 package is a complete experience. Every element is intentionally chosen. The order is never accidental.',
                'unboxing_cta_label' => 'Discover the full experience →',
                'unboxing_step_1_title' => 'Welcome Card',
                'unboxing_step_1_desc' => 'The first thing you see. Personal, warm, hand-drawn.',
                'unboxing_step_2_title' => "Founder's Letter",
                'unboxing_step_2_desc' => 'The story of Maison Anversa. Written by the founder.',
                'unboxing_step_3_desc' => 'Leather cover. Your place in the story.',
                'unboxing_step_4_desc' => "Founder's seal. Signature. Your edition number.",
                'unboxing_step_5_desc' => 'Invitation to the first 100 of Maison Anversa.',
                'unboxing_step_6_desc' => 'In a premium canvas dust cover. Last. As it should be.',
                'circle_eyebrow' => 'The first 100',
                'circle_title_prefix' => 'The',
                'circle_body' => 'Not the first 100 customers. The first 100 people who believed before everyone knew.',
                'circle_benefit_1_title' => 'Early Access',
                'circle_benefit_1_desc' => 'First access to all future releases — at least 48h before the general public.',
                'circle_benefit_2_title' => 'Exclusive Events',
                'circle_benefit_2_desc' => 'Personal invitations to Maison Anversa events and product presentations.',
                'circle_benefit_3_title' => 'Behind the Scenes',
                'circle_benefit_3_desc' => 'Personal updates from the founder about the brand and products.',
                'circle_benefit_4_title' => 'Name Registration',
                'circle_benefit_4_desc' => 'Your name in the official Founding Circle register — a permanent part of the brand archive.',
                'circle_benefit_5_title' => 'Unique Number',
                'circle_benefit_5_desc' => 'Your edition number (001–100) on racket, certificate and passport. Forever.',
                'circle_benefit_6_title' => 'Priority Support',
                'circle_benefit_6_desc' => 'Personal reply from the founder.',
                'circle_cta_label' => 'More about the Founding Circle →',
                'content_card_1_eye' => 'The Manifesto',
                'content_card_1_title' => 'Our convictions. Our promise. Our direction.',
                'content_card_1_link' => 'Read the Manifesto →',
                'content_card_2_title' => 'Stories about sport, culture, design and life.',
                'content_card_2_desc' => 'The Maison Anversa Journal — stories that explain the world from our heritage perspective.',
                'content_card_2_link' => 'Explore the Journal →',
                'content_card_3_title' => 'Maison Anversa in your padel club.',
                'content_card_3_desc' => 'A physical presence in selected padel clubs — product, story and community in one place.',
                'content_card_3_link' => 'Discover Club Corner →',
                'content_card_4_eye' => 'The founder',
                'content_card_4_title' => 'The vision. The story. The mission.',
                'content_card_4_desc' => 'A house built from conviction, step by step.',
                'content_card_4_link' => 'Read our story →',
                'newsletter_eyebrow' => 'The Heritage Letter',
                'newsletter_title_line1' => 'Join the',
                'newsletter_body' => 'Be the first to receive stories, news and exclusive invitations from Maison Anversa.',
            ],
            'fr' => [
                'marquee_item_1' => 'Conçu pour des générations',
                'marquee_item_6' => 'Anvers, Belgique',
                'marquee_item_7' => '100 pièces',
                'marquee_item_8' => 'Chacune numérotée',
                'intro_eyebrow' => 'Pourquoi nous existons',
                'intro_quote' => "Le style ne s'arrête pas là où commence le sport.",
                'story_eyebrow' => 'Notre histoire',
                'story_title' => 'Tout commence par un café.',
                'story_body' => "Un café. Le style. La ville. Puis le terrain. Maison Anversa n'est pas née d'un business plan, mais d'un amour pour le café, la mode, l'histoire et le sport. Une maison où se rencontrent sport, style, culture et savoir-faire.",
                'story_cta_label' => 'Lire notre histoire →',
                'story_panel_location' => 'Anvers · Belgique · Depuis 2026',
                'story_value_1_title' => 'Patrimoine Européen',
                'story_value_1_desc' => 'Inspiré par des siècles de culture européenne et de valeurs classiques.',
                'story_value_2_title' => 'Savoir-faire',
                'story_value_2_desc' => 'Les matériaux les plus raffinés. Une attention minutieuse à chaque détail.',
                'story_value_3_title' => 'Communauté',
                'story_value_3_desc' => 'Rassembler des personnes qui partagent les mêmes valeurs.',
                'story_value_4_title' => 'Bâti pour Durer',
                'story_value_4_desc' => "Des produits et expériences qui résistent à l'épreuve du temps.",
                'antwerp_eyebrow' => 'Enracinée à Anvers',
                'antwerp_title' => 'Une ville tournée vers le monde.',
                'antwerp_body' => "Ici, chaque journée commence de la même façon : un café pendant que la ville s'éveille. Anvers est une ville portuaire où se croisent commerce, culture, mode et idées. Historique sans jamais rester immobile. Anversa est le nom italien d'Anvers : une maison enracinée dans cette ville, le regard tourné vers l'Europe.",
                'antwerp_stat_1_line2' => 'à Anvers',
                'antwerp_stat_2_line1' => 'Pièces',
                'antwerp_stat_3_line1' => 'Ville qui nous porte',
                'antwerp_image_alt' => "Anvers à l'heure dorée",
                'antwerp_image_caption' => 'Anvers · Belgique · Depuis 2026',
                'product_eyebrow' => 'Maison Anversa — Founding Edition',
                'product_title_line1' => 'Les premiers.',
                'product_title_line2' => "L'original.",
                'product_title_line3' => 'À vous.',
                'product_fallback_intro' => 'La Founding Edition est limitée à 100 pièces numérotées et ne sera jamais reproduite.',
                'product_cta_label' => 'Découvrir la raquette →',
                'product_cover_location' => 'Anvers · Belgique',
                'product_status_available' => 'Disponible',
                'product_status_coming_soon' => 'Bientôt',
                'product_status_sold_out' => 'Épuisé',
                'product_pieces_line1' => 'Pièces seulement',
                'product_pieces_line2' => 'Europe',
                'product_numbered_line1' => 'Chaque pièce individuellement',
                'product_numbered_line2' => 'numérotée',
                'product_feature_1' => 'Cadre carbone',
                'product_feature_2' => 'Face de frappe en titane',
                'product_feature_3' => 'Poignée en cuir véritable',
                'product_feature_4' => 'Heritage Certificate + Passport',
                'product_feature_5' => 'Invitation Founding Circle',
                'product_feature_6' => 'Emballage premium',
                'product_fallback_name' => 'Heritage Nº 001',
                'register_eyebrow' => 'Le registre du Founding Circle',
                'register_title' => 'Cent places. Un premier chapitre.',
                'register_body' => "Chaque membre du Founding Circle est inscrit au registre officiel de la Maison, sous le numéro qu'il a choisi. Une fois les cent places prises, le premier chapitre se referme pour toujours.",
                'register_cta_label' => 'Voir le registre',
                'register_counter_label' => 'Places prises',
                'unboxing_eyebrow' => "L'Heritage Experience",
                'unboxing_title_line1' => 'Plus qu’',
                'unboxing_title_line2' => 'une raquette.',
                'unboxing_body' => "Chaque coffret Heritage Nº 001 est une expérience complète. Chaque élément est choisi avec intention. L'ordre n'est jamais le fruit du hasard.",
                'unboxing_cta_label' => "Découvrir l'expérience complète →",
                'unboxing_step_1_title' => 'Carte de bienvenue',
                'unboxing_step_1_desc' => 'La première chose que vous voyez. Personnel, chaleureux, dessiné à la main.',
                'unboxing_step_2_title' => 'Lettre du fondateur',
                'unboxing_step_2_desc' => "L'histoire de Maison Anversa. Écrite par le fondateur.",
                'unboxing_step_3_desc' => "Couverture en cuir. Votre place dans l'histoire.",
                'unboxing_step_4_desc' => "Sceau du fondateur. Signature. Votre numéro d'édition.",
                'unboxing_step_5_desc' => 'Invitation aux 100 premiers de Maison Anversa.',
                'unboxing_step_6_desc' => 'Dans une housse en toile premium. En dernier. Comme il se doit.',
                'circle_eyebrow' => 'Les 100 premiers',
                'circle_title_prefix' => 'Le',
                'circle_body' => 'Pas les 100 premiers clients. Les 100 premières personnes qui y ont cru avant que tout le monde ne sache.',
                'circle_benefit_1_title' => 'Accès Anticipé',
                'circle_benefit_1_desc' => 'Accès en priorité à toutes les futures sorties — au moins 48h avant le grand public.',
                'circle_benefit_2_title' => 'Événements exclusifs',
                'circle_benefit_2_desc' => 'Invitations personnelles aux événements et présentations de produits Maison Anversa.',
                'circle_benefit_3_title' => 'Dans les Coulisses',
                'circle_benefit_3_desc' => 'Mises à jour personnelles du fondateur sur la marque et les produits.',
                'circle_benefit_4_title' => 'Enregistrement du Nom',
                'circle_benefit_4_desc' => 'Votre nom dans le registre officiel du Founding Circle — partie permanente des archives de la marque.',
                'circle_benefit_5_title' => 'Numéro Unique',
                'circle_benefit_5_desc' => "Votre numéro d'édition (001–100) sur la raquette, le certificat et le passeport. Pour toujours.",
                'circle_benefit_6_title' => 'Support Prioritaire',
                'circle_benefit_6_desc' => 'Réponse personnelle du fondateur.',
                'circle_cta_label' => 'En savoir plus sur le Founding Circle →',
                'content_card_1_eye' => 'Le Manifeste',
                'content_card_1_title' => 'Nos convictions. Notre promesse. Notre direction.',
                'content_card_1_link' => 'Lire le Manifeste →',
                'content_card_2_title' => "Des histoires de sport, de culture, de design et d'art de vivre.",
                'content_card_2_desc' => 'Le Journal de Maison Anversa — des récits qui expliquent le monde depuis notre vision du patrimoine.',
                'content_card_2_link' => 'Découvrir le Journal →',
                'content_card_3_title' => 'Maison Anversa dans votre club de padel.',
                'content_card_3_desc' => 'Une présence physique dans des clubs de padel sélectionnés — produit, récit et communauté au même endroit.',
                'content_card_3_link' => 'Découvrir Club Corner →',
                'content_card_4_eye' => 'Le fondateur',
                'content_card_4_title' => "La vision. L'histoire. La mission.",
                'content_card_4_desc' => 'Une maison bâtie par conviction, pas à pas.',
                'content_card_4_link' => 'Lire notre histoire →',
                'newsletter_eyebrow' => 'La Heritage Letter',
                'newsletter_title_line1' => 'Rejoignez la',
                'newsletter_body' => 'Recevez en avant-première les histoires, les nouvelles et les invitations exclusives de Maison Anversa.',
            ],
            default => [],
        };
    }

    public function copy(string $column, string $locale): string
    {
        if (in_array($column, self::UNTRANSLATED_COLUMNS, true)) {
            return (string) $this->getAttribute($column);
        }

        return $this->translated($column, $locale);
    }
}

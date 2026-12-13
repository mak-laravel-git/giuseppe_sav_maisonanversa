<?php

use App\Models\Product;
use App\Support\Imagery;
use Illuminate\Support\Facades\File;

test('the home page receives the edition figures from inventory', function () {
    $this->get('/nl')->assertOk()->assertInertia(fn ($page) => $page
        ->component('maison/home')
        ->where('edition.reserved', 0)
        ->where('edition.total', 100)
        ->where('edition.available', 99)
        ->where('edition.soldOut', false)
    );
});

test('available stock is the unsold sellable pieces', function () {
    $this->get('/nl')->assertInertia(fn ($page) => $page
        ->where('edition.available', 99)
        ->where('edition.sellable', 99)
        ->where('edition.archived', 1)
    );
});

test('the home page wires the progress bar to the live places taken', function () {
    $source = file_get_contents(resource_path('js/components/maison/home/home-preorder.tsx'));

    expect($source)
        ->toContain('taken_count: taken, places_total: total')
        ->toContain('{shown} / {total}')
        ->toContain('IntersectionObserver')
        ->toContain('role="progressbar"')
        ->not->toContain('Manually updated');
});

test('the hero stock counter reads the live places remaining, not a hardcoded remainder', function () {
    $source = file_get_contents(resource_path('js/components/maison/home/home-hero.tsx'));

    expect($source)
        ->toContain('foundingRegister.remaining_count')
        ->not->toContain('>27<')
        ->not->toContain("'27'");
});

test('the home marquee sits on chocolate with cream type', function () {
    $source = file_get_contents(resource_path('js/components/maison/home/home-marquee.tsx'));

    expect($source)
        ->toContain('bg-choc')
        ->toContain('text-cream/85')
        ->toContain('border-gold/15')
        ->toContain('items.map')
        ->not->toContain('bg-cream')
        ->not->toContain('bg-gold/8')
        ->not->toContain('mask-image');
});

test('the home hero uses the mansion photograph as its full-bleed backdrop', function () {
    $source = file_get_contents(resource_path('js/components/maison/home/home-hero.tsx'));

    expect($source)
        ->toContain('asset="hero-mansion"')
        ->toContain('className="absolute inset-0 h-full w-full"')
        ->not->toContain('-z-10');

    expect(Imagery::existingPaths())
        ->toContain('images/brand/hero-mansion.png');
});

test('the home hero eyebrow tagline and ghost links use warm ivory cream', function () {
    $source = file_get_contents(resource_path('js/components/maison/home/home-hero.tsx'));

    expect($source)
        ->toContain('tracking-[0.4em] text-cream uppercase before:inline-block')
        ->toContain('tracking-[0.35em] text-cream uppercase')
        ->toContain('text-cream border-cream/35')
        ->not->toContain('tracking-[0.4em] text-gold')
        ->not->toContain('tracking-[0.35em] text-gold');
});

test('the mansion photograph is on disk under the public brand path', function () {
    expect(public_path('images/brand/hero-mansion.png'))->toBeFile();
});

test('the antwerp section fills its portrait frame with the cityscape photograph', function () {
    expect(public_path('images/brand/antwerp-cityscape.png'))->toBeFile();

    $source = file_get_contents(resource_path('js/components/maison/home/home-antwerp.tsx'));

    expect($source)
        ->toContain('asset="antwerp-cityscape"')
        ->toContain('aspect-4/5')
        ->toContain('object-cover');

    expect(Imagery::existingPaths())
        ->toContain('images/brand/antwerp-cityscape.png');
});

test('the home product section keeps the three-column founding edition layout', function () {
    expect(public_path('images/product/heritage-001-front.png'))->toBeFile();

    $source = file_get_contents(resource_path('js/components/maison/home/home-product.tsx'));

    expect($source)
        ->toContain('ma-lg:grid-cols-[1fr_1.3fr_1fr]')
        ->toContain('ProductCover')
        ->toContain('aspect-3/4')
        ->toContain('001 / {totalLabel}')
        ->toContain('content.piecesLine1')
        ->not->toContain('hidden ma-lg:block');

    expect(Imagery::existingPaths())
        ->toContain('images/product/heritage-001-front.png');
});

test('the home page product block reads name intro features cover and status from the founding product', function () {
    $product = Product::founding();
    expect($product)->not->toBeNull();

    $trust = $product->sections()->where('key', 'trust')->first();
    expect($trust)->not->toBeNull();

    $trust->items()->delete();
    $trust->items()->create(['title' => 'Carbon frame', 'icon' => '◇', 'sort_order' => 0]);
    $trust->items()->create(['title' => 'Slagvlak in titanium', 'icon' => '◇', 'sort_order' => 1]);

    $product->forceFill([
        'description' => 'Dashboard intro for the homepage block.',
        'eyebrow' => 'Dashboard eyebrow',
        'edition_total' => 100,
        'gallery' => ['heritage-001-front'],
    ])->saveQuietly();

    $this->get('/nl')->assertOk()->assertInertia(fn ($page) => $page
        ->component('maison/home')
        ->where('product.name', $product->fresh()->translated('name', 'nl'))
        ->where('product.eyebrow', 'Dashboard eyebrow')
        ->where('product.intro', 'Dashboard intro for the homepage block.')
        ->where('product.cover', 'heritage-001-front')
        ->where('product.edition_total', 100)
        ->where('product.features', ['Carbon frame', 'Slagvlak in titanium'])
    );
});

test('the home page falls back to specs when trust badges are empty', function () {
    $product = Product::founding();
    expect($product)->not->toBeNull();

    $trust = $product->sections()->where('key', 'trust')->first();
    $specs = $product->sections()->where('key', 'specs')->first();
    expect($trust)->not->toBeNull();
    expect($specs)->not->toBeNull();

    $trust->items()->delete();
    $specs->items()->delete();
    $specs->items()->create([
        'title' => 'Frame',
        'body' => 'Carbon',
        'sort_order' => 0,
    ]);
    $specs->items()->create([
        'title' => 'Face',
        'body' => 'Titanium',
        'sort_order' => 1,
    ]);

    $this->get('/nl')->assertOk()->assertInertia(fn ($page) => $page
        ->where('product.features', ['Frame: Carbon', 'Face: Titanium'])
    );
});

test('the content grid uses crawlable links rather than click handlers on divs', function () {
    $source = file_get_contents(resource_path('js/components/maison/home/home-content-grid.tsx'));

    expect($source)
        ->toContain('MaisonLink')
        ->not->toContain('onClick={() =>');
});

test('the content grid is one column on small, two on medium, and four on large', function () {
    expect(public_path('images/product/heritage-001-detail-gravure.png'))->toBeFile();

    $source = file_get_contents(resource_path('js/components/maison/home/home-content-grid.tsx'));

    expect($source)
        ->toContain('grid-cols-1')
        ->toContain('ma-md:grid-cols-2')
        ->toContain('ma-lg:grid-cols-4')
        ->toContain('content.cards.map');

    expect(Imagery::existingPaths())
        ->toContain('images/product/heritage-001-detail-gravure.png');
});

test('the home story section keeps a three-column layout with values always visible', function () {
    $source = file_get_contents(resource_path('js/components/maison/home/home-story.tsx'));

    expect($source)
        ->toContain('ma-lg:grid-cols-[1fr_1.1fr_1fr]')
        ->toContain('ma-md:grid-cols-2')
        ->toContain('content.values.map')
        ->toContain('content.panelBrand')
        ->toContain('content.panelTagline')
        ->toContain('content.panelLocation')
        ->toContain('+')
        ->toContain('bg-choc2')
        ->toContain('rounded-full border border-gold')
        ->not->toContain('hidden flex-col');
});

test('homepage verhaalteksten match the revision_2 PDF in all locales', function () {
    $this->get('/nl')->assertOk()->assertInertia(fn ($page) => $page
        ->component('maison/home')
        ->where('homeContent.intro.eyebrow', 'Waarom we bestaan')
        ->where('homeContent.intro.quote', 'Stijl stopt niet waar sport begint.')
        ->where('homeContent.story.eyebrow', 'Ons verhaal')
        ->where('homeContent.story.title', 'Alles begint bij een koffie.')
        ->where('homeContent.story.ctaLabel', 'Lees ons verhaal →')
        ->where('homeContent.antwerp.eyebrow', 'Geworteld in Antwerpen')
        ->where('homeContent.antwerp.title', 'Een stad die altijd naar buiten keek.')
        ->where('homeContent.antwerp.stat3Line1', 'Stad die ons draagt')
        ->where('homeContent.unboxing.steps.1.title', 'Oprichtersbrief')
        ->where('homeContent.contentGrid.cards.3.eye', 'De oprichter')
        ->where('homeContent.contentGrid.cards.3.title', 'De visie. Het verhaal. De missie.')
        ->where('homeContent.manifesto.line', 'Every legacy begins with a first chapter.')
    );

    $this->get('/en')->assertOk()->assertInertia(fn ($page) => $page
        ->where('homeContent.intro.eyebrow', 'Why we exist')
        ->where('homeContent.intro.quote', "Style doesn't stop where sport begins.")
        ->where('homeContent.story.eyebrow', 'Our story')
        ->where('homeContent.story.title', 'Everything begins with a coffee.')
        ->where('homeContent.story.body', 'Coffee. Style. The city. And then the court. Maison Anversa did not start from a business plan, but from a love of coffee, fashion, history and sport. One house where sport, style, culture and craftsmanship come together.')
        ->where('homeContent.antwerp.eyebrow', 'Rooted in Antwerp')
        ->where('homeContent.antwerp.title', 'A city that always looked outward.')
        ->where('homeContent.unboxing.steps.1.title', "Founder's Letter")
        ->where('homeContent.contentGrid.cards.3.eye', 'The founder')
        ->where('homeContent.manifesto.line', 'Every legacy begins with a first chapter.')
    );

    $this->get('/fr')->assertOk()->assertInertia(fn ($page) => $page
        ->where('homeContent.intro.eyebrow', 'Pourquoi nous existons')
        ->where('homeContent.intro.quote', "Le style ne s'arrête pas là où commence le sport.")
        ->where('homeContent.story.eyebrow', 'Notre histoire')
        ->where('homeContent.story.title', 'Tout commence par un café.')
        ->where('homeContent.antwerp.eyebrow', 'Enracinée à Anvers')
        ->where('homeContent.antwerp.title', 'Une ville tournée vers le monde.')
        ->where('homeContent.unboxing.steps.1.title', 'Lettre du fondateur')
        ->where('homeContent.contentGrid.cards.3.eye', 'Le fondateur')
        ->where('homeContent.manifesto.line', 'Every legacy begins with a first chapter.')
    );

    $manifesto = File::get(resource_path('js/components/maison/home/home-manifesto.tsx'));

    expect($manifesto)
        ->toContain('content.line')
        ->not->toContain('t(');

    foreach (File::files(resource_path('js/components/maison/home')) as $file) {
        if (! in_array($file->getExtension(), ['ts', 'tsx'], true)) {
            continue;
        }

        expect($file->getContents())->not->toContain('Yusuf');
    }
});

test('the document sets the right light and the once-per-session flag before the first paint', function () {
    $this->get('/nl')
        ->assertOk()
        ->assertSee('root.dataset.light', false)
        ->assertSee('maison.opening.seen', false)
        ->assertDontSee('maison-boot-cover', false);
});

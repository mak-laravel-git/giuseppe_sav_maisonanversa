<?php

use App\Jobs\TranslateModelJob;
use App\Models\Faq;
use App\Models\ProductFaq;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/** The product question as it stands on the live site, with an English and a French translation. */
function numberChoiceProductFaq(): ProductFaq
{
    $faq = ProductFaq::factory()->create([
        'question' => 'Kan ik mijn nummer kiezen?',
        'answer' => 'Ja. Je kiest zelf je nummer bij het afrekenen, uit de nummers die nog vrij zijn (002–100). Nº 001 blijft in het archief van het Huis.',
    ]);

    $faq->translations()->delete();
    $faq->translations()->createMany([
        [
            'locale' => 'en',
            'column' => 'answer',
            'value' => 'Yes. You can choose your own number at checkout from those still available (002–100).',
            'source_hash' => $faq->translationSourceHash('answer'),
        ],
        [
            'locale' => 'fr',
            'column' => 'answer',
            'value' => 'Oui. Vous choisissez vous-même votre numéro lors du paiement, parmi les numéros encore disponibles (002–100).',
            'source_hash' => 'stale',
        ],
    ]);

    return $faq;
}

/** @return array<string, array<int, object>> */
function numberChoiceSnapshot(): array
{
    return collect(['faqs', 'product_faqs', 'translations'])
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->all()])
        ->all();
}

test('a dry run lists the new texts and writes nothing', function () {
    numberChoiceProductFaq();
    $before = numberChoiceSnapshot();

    $this->artisan('faq:apply-number-choice-copy', ['--dry-run' => true])
        ->expectsOutputToContain('Dry run: nothing was written.')
        ->assertSuccessful();

    expect(numberChoiceSnapshot())->toEqual($before);
});

test('the product answer is reworded in every language without queueing DeepL', function () {
    $faq = numberChoiceProductFaq();
    Queue::fake([TranslateModelJob::class]);

    $this->artisan('faq:apply-number-choice-copy')->assertSuccessful();

    $faq = $faq->fresh();
    $hashes = $faq->translations->pluck('source_hash', 'locale');

    expect($faq->translated('answer', 'nl'))->toBe('Ja. Je kiest zelf je nummer wanneer je het racket in je winkelmand legt, uit de nummers die nog vrij zijn (002–100). Nº 001 blijft in het archief van het Huis.')
        ->and($faq->translated('answer', 'en'))->toBe('Yes. You can choose your own number when you add the racket to your cart, from those still available (002–100).')
        ->and($faq->translated('answer', 'fr'))->toBe('Oui. Vous choisissez vous-même votre numéro lorsque vous ajoutez la raquette à votre panier, parmi les numéros encore disponibles (002–100).')
        ->and($hashes['en'])->toBe($faq->translationSourceHash('answer'))
        ->and($hashes['fr'])->toBe('stale');
    Queue::assertNotPushed(TranslateModelJob::class);
});

test('the contact answers are reworded', function (string $old, string $new) {
    $faq = Faq::factory()->contact()->create(['answer' => "{$old}. Rest."]);

    $this->artisan('faq:apply-number-choice-copy')->assertSuccessful();

    expect($faq->fresh()->answer)->toBe("{$new}. Rest.");
})->with([
    'Dutch delivery' => ['Je kiest je nummer zelf bij het afrekenen', 'Je kiest je nummer zelf wanneer je het racket in je winkelmand legt'],
    'Dutch personalisation' => ['Een nummer, dat je zelf kiest bij het afrekenen', 'Een nummer, dat je zelf kiest wanneer je het racket in je winkelmand legt'],
    'English delivery' => ['You choose your own number at checkout', 'You choose your own number when you add the racket to your cart'],
    'English personalisation' => ['Its own number, which you choose at checkout', 'Its own number, which you choose when you add the racket to your cart'],
    'French delivery' => ['Vous choisissez vous-même votre numéro lors du paiement', 'Vous choisissez vous-même votre numéro lorsque vous ajoutez la raquette à votre panier'],
    'French personalisation' => ['Son numéro, que vous choisissez lors du paiement', 'Son numéro, que vous choisissez lorsque vous ajoutez la raquette à votre panier'],
]);

test('other answers stay untouched and a second run changes nothing', function () {
    $other = Faq::factory()->contact()->create(['answer' => 'Betalen doe je bij het afrekenen.']);
    numberChoiceProductFaq();

    $this->artisan('faq:apply-number-choice-copy')->assertSuccessful();
    $after = numberChoiceSnapshot();
    $this->artisan('faq:apply-number-choice-copy')
        ->expectsOutputToContain('Updated 0 texts.')
        ->assertSuccessful();

    expect(numberChoiceSnapshot())->toEqual($after)
        ->and($other->fresh()->answer)->toBe('Betalen doe je bij het afrekenen.');
});

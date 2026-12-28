<?php

namespace App\Console\Commands\Product;

use App\Models\Faq;
use App\Models\ProductFaq;
use App\Models\Translation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Applies the client's wording for choosing a number (28 Dec 2026): it happens
 * when the racket goes into the cart, not at checkout.
 *
 * Only the listed phrases inside FAQ answers are replaced; the rest of each text
 * stays as it is. DeepL is not queued, and translations that matched their source
 * text keep matching it.
 */
#[Signature('faq:apply-number-choice-copy {--dry-run : Show what would change without writing}')]
#[Description('Say in the product and contact FAQ that the number is chosen when adding the racket to the cart')]
class ApplyNumberChoiceFaqCopy extends Command
{
    /**
     * @var array<string, string>
     */
    private const PHRASES = [
        'Je kiest zelf je nummer bij het afrekenen' => 'Je kiest zelf je nummer wanneer je het racket in je winkelmand legt',
        'Je kiest je nummer zelf bij het afrekenen' => 'Je kiest je nummer zelf wanneer je het racket in je winkelmand legt',
        'dat je zelf kiest bij het afrekenen' => 'dat je zelf kiest wanneer je het racket in je winkelmand legt',
        'You can choose your own number at checkout from' => 'You can choose your own number when you add the racket to your cart, from',
        'You choose your own number at checkout' => 'You choose your own number when you add the racket to your cart',
        'which you choose at checkout' => 'which you choose when you add the racket to your cart',
        'Vous choisissez vous-même votre numéro lors du paiement' => 'Vous choisissez vous-même votre numéro lorsque vous ajoutez la raquette à votre panier',
        'que vous choisissez lors du paiement' => 'que vous choisissez lorsque vous ajoutez la raquette à votre panier',
    ];

    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');

        $changes = DB::transaction(fn (): int => $this->applyTo(Faq::class, $isDryRun)
            + $this->applyTo(ProductFaq::class, $isDryRun));

        $this->info($isDryRun
            ? "{$changes} texts would change. Dry run: nothing was written."
            : "Updated {$changes} texts.");

        return self::SUCCESS;
    }

    /**
     * @param  class-string<Faq|ProductFaq>  $modelClass
     */
    private function applyTo(string $modelClass, bool $isDryRun): int
    {
        $changes = 0;

        foreach ($modelClass::query()->orderBy('id')->get() as $faq) {
            $label = class_basename($modelClass)." {$faq->id}";
            $oldHash = $faq->translationSourceHash('answer');
            $newAnswer = $this->reworded((string) $faq->answer);
            $isSourceChanged = $newAnswer !== $faq->answer;

            if ($isSourceChanged) {
                $this->report("{$label} · source", (string) $faq->answer, $newAnswer);
                $faq->answer = $newAnswer;
                $changes++;

                if (! $isDryRun) {
                    $faq->saveQuietly();
                }
            }

            $rows = $faq->translations->filter(fn (Translation $row): bool => $row->column === 'answer');

            foreach ($rows as $row) {
                $newValue = $this->reworded((string) $row->value);

                if ($newValue !== $row->value) {
                    $this->report("{$label} · {$row->locale}", (string) $row->value, $newValue);
                    $row->value = $newValue;
                    $changes++;
                }

                if ($isSourceChanged && $row->source_hash === $oldHash) {
                    $row->source_hash = $faq->translationSourceHash('answer');
                }

                if (! $isDryRun && $row->isDirty()) {
                    $row->save();
                }
            }
        }

        return $changes;
    }

    private function reworded(string $text): string
    {
        return strtr($text, self::PHRASES);
    }

    private function report(string $label, string $current, string $new): void
    {
        $this->line("<fg=yellow>{$label}</>");
        $this->line('  now: '.$current);
        $this->line('  new: '.$new);
    }
}

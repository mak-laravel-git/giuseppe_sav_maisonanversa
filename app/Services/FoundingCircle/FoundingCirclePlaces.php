<?php

namespace App\Services\FoundingCircle;

use App\Enums\EditionPieceStatus;
use App\Models\EditionPiece;
use App\Models\FoundingCircleRegisterEntry;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Which of the Founding Circle numbers are taken: Maison Archive, reserved (paid)
 * and inscribed. An unpaid checkout hold does not take a place.
 */
class FoundingCirclePlaces
{
    public function total(?Product $product): int
    {
        return (int) ($product?->edition_total ?? 100);
    }

    /**
     * @return Collection<int, int>
     */
    public function archivedNumbers(?Product $product): Collection
    {
        if ($product === null) {
            return collect();
        }

        return $this->withinEdition(
            collect($product->archiveEditionNumberList())
                ->merge($this->pieceNumbers($product, [EditionPieceStatus::Archive])),
            $product,
        );
    }

    /**
     * Every taken number once, whether the register, the racket or both record it.
     *
     * @return Collection<int, int>
     */
    public function takenNumbers(?Product $product): Collection
    {
        $registered = FoundingCircleRegisterEntry::query()
            ->whereNotNull('edition_number')
            ->pluck('edition_number');

        $sold = $product !== null
            ? $this->pieceNumbers($product, [EditionPieceStatus::Allocated, EditionPieceStatus::Returning])
            : collect();

        return $this->withinEdition(
            $this->archivedNumbers($product)->merge($registered)->merge($sold),
            $product,
        );
    }

    /**
     * @param  list<EditionPieceStatus>  $statuses
     * @return Collection<int, int>
     */
    private function pieceNumbers(Product $product, array $statuses): Collection
    {
        return EditionPiece::query()
            ->where('product_id', $product->id)
            ->whereIn('status', $statuses)
            ->pluck('edition_number')
            ->map(fn (string $label): int => $product->parseEditionSequence($label))
            ->toBase();
    }

    /**
     * @param  Collection<int, mixed>  $numbers
     * @return Collection<int, int>
     */
    private function withinEdition(Collection $numbers, ?Product $product): Collection
    {
        $total = $this->total($product);

        return $numbers
            ->map(fn (mixed $number): int => (int) $number)
            ->filter(fn (int $number): bool => $number >= 1 && $number <= $total)
            ->unique()
            ->values();
    }
}

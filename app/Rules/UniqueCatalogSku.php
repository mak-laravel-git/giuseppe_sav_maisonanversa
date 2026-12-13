<?php

namespace App\Rules;

use App\Support\CatalogSku;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueCatalogSku implements ValidationRule
{
    public function __construct(
        private ?int $ignoreProductId = null,
        private ?int $ignoreVariantId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $sku = CatalogSku::normalize($value);

        if ($sku === null) {
            return;
        }

        if (CatalogSku::isTaken($sku, $this->ignoreProductId, $this->ignoreVariantId)) {
            $fail(__('This SKU is already used by another product or option.'));
        }
    }
}

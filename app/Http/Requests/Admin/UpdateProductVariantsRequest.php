<?php

namespace App\Http\Requests\Admin;

use App\Models\ProductVariant;
use App\Rules\UniqueCatalogSku;
use App\Support\CatalogSku;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

class UpdateProductVariantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $variants = collect((array) $this->input('variants', []))
            ->map(function (mixed $row): array {
                $row = is_array($row) ? $row : [];
                $row['sku'] = CatalogSku::normalize($row['sku'] ?? null);

                return $row;
            })
            ->values()
            ->all();

        $this->merge(['variants' => $variants]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'variants' => ['present', 'array', 'max:'.ProductVariant::MAX_PER_PRODUCT],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:120'],
            'variants.*.name_en' => ['nullable', 'string', 'max:120'],
            'variants.*.name_fr' => ['nullable', 'string', 'max:120'],
            'variants.*.stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variants.*.amount' => ['nullable', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'variants.*.sku' => ['nullable', 'string', 'max:64'],
            'variants.*.image' => ['nullable', File::image()->max(5 * 1024)],
            'variants.*.remove_image' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $rows = array_values((array) $this->input('variants', []));

            if (CatalogSku::hasDuplicates(array_column($rows, 'sku'))) {
                $validator->errors()->add('variants', __('Each option needs its own SKU.'));
            }

            foreach ($rows as $index => $row) {
                $sku = CatalogSku::normalize($row['sku'] ?? null);

                if ($sku === null) {
                    continue;
                }

                $ignoreVariantId = isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null;

                (new UniqueCatalogSku(ignoreVariantId: $ignoreVariantId))->validate(
                    "variants.{$index}.sku",
                    $sku,
                    fn (string $message) => $validator->errors()->add("variants.{$index}.sku", $message),
                );
            }
        });
    }
}

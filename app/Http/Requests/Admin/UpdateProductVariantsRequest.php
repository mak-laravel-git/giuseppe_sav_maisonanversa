<?php

namespace App\Http\Requests\Admin;

use App\Models\ProductVariant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductVariantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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
        ];
    }
}

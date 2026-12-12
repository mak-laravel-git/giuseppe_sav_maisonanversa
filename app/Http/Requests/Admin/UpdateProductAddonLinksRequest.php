<?php

namespace App\Http\Requests\Admin;

use App\Models\ProductAddonLink;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductAddonLinksRequest extends FormRequest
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
            'addons' => ['present', 'array', 'max:'.ProductAddonLink::MAX_PER_PRODUCT],
            'addons.*.addon_product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
        ];
    }
}

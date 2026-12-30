<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSiteSettingRequest extends FormRequest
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
            'phone' => ['nullable', 'string', 'max:32'],
            'whatsapp' => ['required', 'string', 'max:32'],
            'email_hello' => ['required', 'email', 'max:255'],
            'email_press' => ['required', 'email', 'max:255'],
            'instagram_url' => ['required', 'url', 'max:255'],
            'return_address' => ['nullable', 'string', 'max:2000'],
            'return_name' => ['nullable', 'string', 'max:120'],
            'return_street' => ['nullable', 'string', 'max:160'],
            'return_house_number' => ['nullable', 'string', 'max:20'],
            'return_postal_code' => ['nullable', 'string', 'max:16'],
            'return_city' => ['nullable', 'string', 'max:120'],
            'return_country' => ['nullable', 'string', 'size:2', Rule::in(array_keys(config('maison.checkout.shipping_countries', [])))],
            'withdrawal_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:50', 'decimal:0,2'],
        ];
    }
}

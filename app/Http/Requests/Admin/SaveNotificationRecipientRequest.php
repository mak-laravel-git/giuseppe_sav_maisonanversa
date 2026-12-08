<?php

namespace App\Http\Requests\Admin;

use App\Enums\NotificationEmailType;
use App\Models\NotificationRecipient;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Create or update a notification recipient. Access is limited to the
 * super-admin and admin roles by the route.
 */
class SaveNotificationRecipientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $recipient = $this->route('notificationRecipient');

        return [
            'email' => [
                'required',
                'string',
                'email:rfc,filter',
                'max:255',
                Rule::unique(NotificationRecipient::class, 'email')->ignore($recipient),
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['distinct', Rule::enum(NotificationEmailType::class)],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => __('Please enter a valid email address.'),
            'email.email' => __('Please enter a valid email address.'),
            'email.unique' => __('This email address is already on the list.'),
            'types.required' => __('Choose at least one notification.'),
            'types.min' => __('Choose at least one notification.'),
        ];
    }
}

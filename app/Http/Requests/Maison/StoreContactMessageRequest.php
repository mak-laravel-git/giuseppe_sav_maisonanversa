<?php

namespace App\Http\Requests\Maison;

use App\Enums\ContactTopic;
use App\Enums\InquiryType;
use App\Services\Inquiry\InquirySubmissionLimiter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The "Write to us" form on the contact page. Every message is in the visitor's
 * language and is reported next to the field it belongs to.
 */
class StoreContactMessageRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'topic' => ['required', Rule::enum(ContactTopic::class)],
            'order_number' => ['nullable', 'string', 'max:50'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Please enter your name.'),
            'name.max' => __('Your name is too long.'),
            'email.required' => __('Please enter a valid email address.'),
            'email.email' => __('Please enter a valid email address.'),
            'topic.required' => __('Please choose a subject.'),
            'topic.Illuminate\Validation\Rules\Enum' => __('Please choose a subject.'),
            'order_number.max' => __('The order number is too long.'),
            'message.required' => __('Please write your message.'),
            'message.min' => __('Please write a little more, so we can help you properly.'),
            'message.max' => __('Your message is too long.'),
            'website.prohibited' => __('Please enter a valid email address.'),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (app(InquirySubmissionLimiter::class)->tooMany($this, InquiryType::Contact)) {
                    $validator->errors()->add(
                        'message',
                        __('You can send at most two messages every 24 hours.'),
                    );
                }
            },
        ];
    }
}

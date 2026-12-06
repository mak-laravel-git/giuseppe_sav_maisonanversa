<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateContactPageRequest;
use App\Models\ContactPageContent;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ContactPageController extends Controller
{
    public function edit(string $locale): Response
    {
        return Inertia::render('admin/contact-page/edit', [
            'contents' => ContactPageContent::editable(),
            'locales' => ContactPageContent::LOCALES,
        ]);
    }

    public function update(UpdateContactPageRequest $request, string $locale): RedirectResponse
    {
        foreach (ContactPageContent::LOCALES as $contentLocale) {
            $content = $request->validated("contents.{$contentLocale}");

            ContactPageContent::query()->updateOrCreate(
                ['locale' => $contentLocale],
                [
                    'greeting_morning' => $this->nullable($content['greeting_morning'] ?? null),
                    'greeting_afternoon' => $this->nullable($content['greeting_afternoon'] ?? null),
                    'greeting_evening' => $this->nullable($content['greeting_evening'] ?? null),
                    'bubble_text' => $this->nullable($content['bubble_text'] ?? null),
                    'direct_rows' => ContactPageContent::cleanRows($content['direct_rows'] ?? []) ?: null,
                ],
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contact page saved.')]);

        return back();
    }

    private function nullable(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

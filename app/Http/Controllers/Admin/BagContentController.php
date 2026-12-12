<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBagContentRequest;
use App\Models\BagContent;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BagContentController extends Controller
{
    public function edit(string $locale): Response
    {
        return Inertia::render('admin/bag-content/edit', [
            'contents' => BagContent::editable(),
            'locales' => BagContent::LOCALES,
            'fields' => BagContent::FIELDS,
        ]);
    }

    public function update(UpdateBagContentRequest $request, string $locale): RedirectResponse
    {
        foreach (BagContent::LOCALES as $contentLocale) {
            $content = $request->validated("contents.{$contentLocale}");
            $values = [];

            foreach (array_keys(BagContent::FIELDS) as $field) {
                $value = trim((string) ($content[$field] ?? ''));
                $values[$field] = $value === '' ? null : $value;
            }

            BagContent::query()->updateOrCreate(['locale' => $contentLocale], $values);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Bag texts saved.')]);

        return back();
    }
}

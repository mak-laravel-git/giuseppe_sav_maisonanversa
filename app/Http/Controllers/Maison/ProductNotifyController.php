<?php

namespace App\Http\Controllers\Maison;

use App\Http\Controllers\Controller;
use App\Http\Requests\Maison\StoreProductNotifyRequest;
use App\Jobs\SyncNotifyRequestsToBrevo;
use App\Models\Product;
use App\Models\ProductNotifyRequest;
use App\Services\ProductNotify\ProductNotifySignup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductNotifyController extends Controller
{
    public function store(
        StoreProductNotifyRequest $request,
        string $locale,
        Product $product,
        ProductNotifySignup $signup,
    ): RedirectResponse {
        abort_unless($product->isVisibleTo($request->user()), 404);

        if (! $product->acceptsNotifyRequestsFrom($request->user())) {
            throw ValidationException::withMessages([
                'email' => __('This product is not accepting sign-ups.'),
            ]);
        }

        $signup->signUp(
            $product,
            $request->validated('email'),
            $request->boolean('newsletter'),
            $request,
            $locale,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('We will let you know'),
        ]);

        return back();
    }

    /**
     * The signed link in the confirmation mail. Opening it a second time shows the
     * same page, so the row is deleted by id instead of being bound.
     */
    public function unsubscribe(string $locale, string $notifyRequest): Response
    {
        $withdrawn = ProductNotifyRequest::query()->whereKey($notifyRequest)->first();

        if ($withdrawn !== null) {
            $withdrawn->delete();
            SyncNotifyRequestsToBrevo::dispatch($withdrawn->email);
        }

        return Inertia::render('maison/product-notify-unsubscribed');
    }
}

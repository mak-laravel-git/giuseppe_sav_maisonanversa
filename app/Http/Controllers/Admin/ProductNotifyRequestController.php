<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ProductNotifyRequestsExport;
use App\Http\Controllers\Controller;
use App\Jobs\SendProductAvailableMails;
use App\Models\Product;
use App\Models\ProductNotifyRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductNotifyRequestController extends Controller
{
    public const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public const PER_PAGE_DEFAULT = 15;

    public function index(Request $request, string $locale, Product $product): Response
    {
        $perPage = (int) $request->query('per_page', (string) self::PER_PAGE_DEFAULT);

        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::PER_PAGE_DEFAULT;
        }

        return Inertia::render('admin/products/notify-requests', [
            'product' => [
                'id' => $product->id,
                'name' => $product->translated('name', $locale),
                'canAnnounce' => $product->canAnnounceAvailability(),
            ],
            'waitingCount' => $product->notifyRequests()->waiting()->count(),
            'notifyRequests' => $product->notifyRequests()
                ->latest('id')
                ->paginate($perPage)
                ->withQueryString()
                ->through(fn (ProductNotifyRequest $notifyRequest): array => [
                    'id' => $notifyRequest->id,
                    'email' => $notifyRequest->email,
                    'locale' => $notifyRequest->locale,
                    'signed_up_at' => $notifyRequest->consent_at?->toIso8601String(),
                    'notified_at' => $notifyRequest->notified_at?->toIso8601String(),
                ]),
            'perPageOptions' => self::PER_PAGE_OPTIONS,
        ]);
    }

    public function send(string $locale, Product $product): RedirectResponse
    {
        if (! $product->canAnnounceAvailability()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Publish the product, set it to active and open it to everyone first.'),
            ]);

            return back();
        }

        SendProductAvailableMails::dispatch($product);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('The availability emails are being sent.'),
        ]);

        return back();
    }

    public function export(string $locale, Product $product): BinaryFileResponse
    {
        return Excel::download(
            new ProductNotifyRequestsExport($product->notifyRequests()->orderBy('id')->get()),
            'notify-'.$product->slug.'.csv',
        );
    }
}

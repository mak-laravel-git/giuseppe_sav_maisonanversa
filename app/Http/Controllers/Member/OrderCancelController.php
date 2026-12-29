<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Returns\ReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Stripe\Exception\ApiErrorException;

class OrderCancelController extends Controller
{
    public function __invoke(Request $request, string $locale, Order $order, ReturnService $returns): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()?->id, 403);

        try {
            $returns->cancelOrderBeforeShipping($order, $request->user());
        } catch (ApiErrorException $exception) {
            report($exception);

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Your order could not be cancelled. Please try again or contact us.'),
            ]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Order cancelled. The refund has been started.'),
        ]);

        return redirect()->route('member.orders.show', [
            'locale' => $locale,
            'order' => $order->id,
        ]);
    }
}

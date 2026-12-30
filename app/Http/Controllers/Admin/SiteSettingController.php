<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSiteSettingRequest;
use App\Models\SiteSetting;
use App\Support\ReturnAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SiteSettingController extends Controller
{
    public function edit(Request $request, string $locale): Response
    {
        $settings = SiteSetting::current();

        return Inertia::render('admin/site-settings/edit', [
            'settings' => [
                'phone' => (string) ($settings->phone ?? ''),
                'whatsapp' => $settings->whatsapp,
                'email_hello' => $settings->email_hello,
                'email_press' => $settings->email_press,
                'instagram_url' => $settings->instagram_url,
                'return_address' => (string) ($settings->return_address ?? ''),
                'return_name' => (string) ($settings->return_name ?? ''),
                'return_street' => (string) ($settings->return_street ?? ''),
                'return_house_number' => (string) ($settings->return_house_number ?? ''),
                'return_postal_code' => (string) ($settings->return_postal_code ?? ''),
                'return_city' => (string) ($settings->return_city ?? ''),
                'return_country' => (string) ($settings->return_country ?? 'BE'),
                'withdrawal_days' => $settings->withdrawal_days,
                'vat_rate' => number_format((float) $settings->vat_rate, 2, '.', ''),
            ],
            'countries' => config('maison.checkout.shipping_countries', []),
            'returnAddress' => ReturnAddress::resolve(),
            'returnAddressComplete' => ReturnAddress::isComplete($settings),
        ]);
    }

    public function update(UpdateSiteSettingRequest $request, string $locale): RedirectResponse
    {
        $data = $request->validated();

        if (! array_key_exists('withdrawal_days', $data) || $data['withdrawal_days'] === null || $data['withdrawal_days'] === '') {
            $data['withdrawal_days'] = null;
        } else {
            $data['withdrawal_days'] = (int) $data['withdrawal_days'];
        }

        SiteSetting::current()->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Site settings saved.')]);

        return back();
    }
}

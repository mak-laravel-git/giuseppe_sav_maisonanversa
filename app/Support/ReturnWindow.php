<?php

namespace App\Support;

use App\Models\SiteSetting;

class ReturnWindow
{
    /**
     * Days after delivery the customer may request a return (SiteSetting, else config).
     */
    public static function withdrawalDays(): int
    {
        $fromSettings = SiteSetting::current()->withdrawal_days;

        if ($fromSettings !== null && (int) $fromSettings > 0) {
            return (int) $fromSettings;
        }

        return max(1, (int) config('maison.returns.withdrawal_days'));
    }
}

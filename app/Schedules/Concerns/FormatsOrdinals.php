<?php

namespace App\Schedules\Concerns;

trait FormatsOrdinals
{
    protected function ordinal(int $n): string
    {
        $locale = app()->getLocale();
        if ($locale !== 'en') {
            // Laravel's __() falls back to the raw key when a translation resolves to
            // an empty string, so locales with no suffix (Polish) store a placeholder
            // space instead of "" — trim it back out here rather than leaking it (or a
            // double space from the surrounding sentence template) into the UI.
            $suffix = trim(__('ordinal_suffix'));

            return $suffix === '' ? (string) $n : $n.$suffix;
        }
        $mod100 = $n % 100;
        $mod10 = $n % 10;
        if ($mod100 >= 11 && $mod100 <= 13) {
            return $n.'th';
        }

        return $n.match ($mod10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };
    }
}

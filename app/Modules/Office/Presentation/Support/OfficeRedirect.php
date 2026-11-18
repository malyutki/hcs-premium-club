<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// Powrót po działaniu Biura na ekran, z którego wysłano formularz (pole "wroc"), wyłącznie w obrębie /biuro.
final class OfficeRedirect
{
    public static function back(Request $request, string $fallback): RedirectResponse
    {
        $target = $request->input('wroc');
        $safe = is_string($target)
            && preg_match('~^/biuro(?:[/?][A-Za-z0-9/_?=&%.\-]*)?$~', $target) === 1
            && ! str_contains($target, '//');

        return redirect($safe ? $target : $fallback);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Support;

use App\Modules\Office\Application\OfficeLogin;
use App\Modules\Office\Domain\OfficeUser;
use Illuminate\Http\Request;

// Stan logowania do Biura w sesji: po haśle konto czeka na kod (najwyżej 10 minut), po kodzie liczy się bezczynność.
final class OfficeSession
{
    public const string PENDING_ID = 'biuro.oczekuje_id';

    public const string PENDING_AT = 'biuro.oczekuje_od';

    public const string LAST_ACTIVITY = 'biuro.ostatnia_aktywnosc';

    public const int IDLE_MINUTES = 30;

    public static function startPending(Request $request, OfficeUser $user): void
    {
        $request->session()->put(self::PENDING_ID, $user->getKey());
        $request->session()->put(self::PENDING_AT, now()->getTimestamp());
    }

    // Konto po poprawnym haśle, które czeka na kod; null, gdy nie ma takiego albo minęło 10 minut.
    public static function pendingUser(Request $request): ?OfficeUser
    {
        $id = $request->session()->get(self::PENDING_ID);
        $at = (int) $request->session()->get(self::PENDING_AT, 0);
        if ($id === null) {
            return null;
        }
        if (now()->getTimestamp() - $at > OfficeLogin::CODE_TTL_MINUTES * 60) {
            self::forgetPending($request);

            return null;
        }

        return OfficeUser::query()->find($id);
    }

    public static function forgetPending(Request $request): void
    {
        $request->session()->forget([self::PENDING_ID, self::PENDING_AT]);
    }

    public static function touch(Request $request): void
    {
        $request->session()->put(self::LAST_ACTIVITY, now()->getTimestamp());
    }

    public static function idle(Request $request): bool
    {
        $last = $request->session()->get(self::LAST_ACTIVITY);

        return ! is_int($last) || now()->getTimestamp() - $last > self::IDLE_MINUTES * 60;
    }
}

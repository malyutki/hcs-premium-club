<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Knowledge\Application\ClinicSchedule;
use App\Modules\Knowledge\Domain\ClinicEpisode;
use Illuminate\Contracts\View\View;

// Piątkowa Klinika PNB w Panelu (plik 02, rozdział 10), od poziomu 0: najbliższe spotkanie i archiwum nagrań.
// Odtwarzacz youtube-nocookie ładuje się dopiero po kliknięciu (wyjątek od zasady 13 z v1, tylko Panel).
final class ClinicController
{
    public function __invoke(ClinicSchedule $schedule): View
    {
        return view('partners::klinika', [
            'meeting' => $schedule->nextMeeting(),
            'episodes' => ClinicEpisode::query()->where('published', true)->archive()->get(),
        ]);
    }
}

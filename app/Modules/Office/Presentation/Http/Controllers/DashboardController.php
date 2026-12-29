<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

// GET /biuro: bez sesji ekran logowania, po zalogowaniu ekran startowy Biura.
final class DashboardController
{
    public function __invoke(Request $request): View
    {
        $user = $request->user('office');
        if (! $user instanceof OfficeUser) {
            return view('office::login');
        }

        return view('office::dashboard', [
            'user' => $user,
            'counts' => [
                'profile' => Partner::query()->whereIn('profile_status', [ProfileStatus::Nowy, ProfileStatus::Dopytanie])->count(),
                'kody' => DiscountCode::query()->where('status', DiscountCodeStatus::Proponowany)->count(),
                'zadania' => OfficeTask::query()->whereNull('done_at')->count(),
                'usuniecia' => OfficeTask::query()->whereNull('done_at')->where('type', OfficeTaskType::ProsbaOUsuniecie)->count(),
            ],
        ]);
    }
}

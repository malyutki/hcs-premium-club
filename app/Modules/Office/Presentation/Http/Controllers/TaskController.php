<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\CompleteOfficeTask;
use App\Modules\Office\Application\ShopTaskMode;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeRedirect;
use App\Modules\Office\Presentation\Support\OfficeText;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// Zadania Biura: otwarte według rodzaju i odhaczanie (kto, kiedy), także prośby o usunięcie konta.
final class TaskController
{
    private const int RECENT_DONE = 30;

    public function index(): View
    {
        $open = OfficeTask::query()->whereNull('done_at')->with('subject')->orderBy('created_at')->orderBy('id')->get();
        $groups = [];
        foreach (OfficeTaskType::cases() as $type) {
            $groups[$type->value] = $open->filter(static fn (OfficeTask $task): bool => $task->type === $type)->values();
        }

        return view('office::tasks', [
            'groups' => $groups,
            'done' => OfficeTask::query()->whereNotNull('done_at')->with(['subject', 'doneBy'])->latest('done_at')->latest('id')->limit(self::RECENT_DONE)->get(),
        ]);
    }

    public function complete(Request $request, OfficeTask $task, CompleteOfficeTask $complete): RedirectResponse
    {
        if (! $request->boolean('potwierdzenie')) {
            return OfficeRedirect::back($request, '/biuro/zadania')
                ->withErrors(['potwierdzenie' => OfficeText::get('bledy.potwierdzenie')], 'zadanie_' . $task->getKey());
        }

        $result = $complete->handle($task, self::user($request), $request->ip());
        $ok = in_array($result, [CompleteOfficeTask::DONE, CompleteOfficeTask::CODE_ACTIVE, CompleteOfficeTask::WAITING_FOR_PAIR], true);

        // Odhaczone "wyłącz stary kod" kończy zmianę: komunikat podaje nowy kod, który zaczął działać.
        $code = $task->payload['code'] ?? '';
        if ($result === CompleteOfficeTask::CODE_ACTIVE && $task->type === OfficeTaskType::WylaczKodWSklepie && is_int($task->payload['pair_task_id'] ?? null)) {
            $code = OfficeTask::query()->find($task->payload['pair_task_id'])?->payload['code'] ?? $code;
        }

        return OfficeRedirect::back($request, '/biuro/zadania')
            ->with($ok ? 'biuro_status' : 'biuro_error', OfficeText::get('zadania.wyniki.' . $result, ['kod' => $code]));
    }

    // "Załatwiam ręcznie": automat sklepu przestaje ruszać zadanie, Biuro kończy je w panelu sklepu i odhacza.
    public function manual(Request $request, OfficeTask $task, ShopTaskMode $mode): RedirectResponse
    {
        return $this->switched($request, 'recznie', $mode->manual($task, self::user($request), $request->ip()));
    }

    // "Spróbuj ponownie": zadanie wraca do automatu i rusza od razu.
    public function retry(Request $request, OfficeTask $task, ShopTaskMode $mode): RedirectResponse
    {
        return $this->switched($request, 'ponow', $mode->retry($task, self::user($request), $request->ip()));
    }

    private function switched(Request $request, string $action, bool $ok): RedirectResponse
    {
        return OfficeRedirect::back($request, '/biuro/zadania')
            ->with($ok ? 'biuro_status' : 'biuro_error', OfficeText::get('zadania.automat.wyniki.' . ($ok ? $action : 'odmowa')));
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Knowledge\Application\ClinicSchedule;
use App\Modules\Knowledge\Domain\ClinicEpisode;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\SharedKernel\Application\Settings;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

// Piątkowa Klinika PNB po stronie Biura (plik 02, rozdziały 10 i 15): najbliższe spotkanie i odcinki archiwum.
// Odcinek dodaje się jednym formularzem, żeby nagranie było w Panelu w minutę.
final class ClinicController
{
    public function index(ClinicSchedule $schedule, Settings $settings): View
    {
        return view('office::klinika', [
            'meeting' => $schedule->nextMeeting(),
            'stored' => [
                'data' => (string) ($settings->get('klinika_data') ?? ''),
                'temat' => (string) $settings->get('klinika_temat'),
                'link' => (string) $settings->get('klinika_link'),
            ],
            'episodes' => ClinicEpisode::query()->archive()->get(),
            'nextNumber' => $schedule->nextEpisodeNumber(),
            'lastFriday' => $schedule->lastMeetingDay(),
        ]);
    }

    public function saveMeeting(Request $request, ClinicSchedule $schedule): RedirectResponse
    {
        $validator = Validator::make($request->only('data', 'temat', 'link'), [
            'data' => ['nullable', 'required_with:temat,link', 'date_format:Y-m-d'],
            'temat' => ['nullable', 'string', 'max:200'],
            'link' => ['nullable', 'string', 'max:500', 'url:https'],
        ], array_merge(ProfileController::messages(), [
            'date_format' => OfficeText::get('bledy.data'),
            'data.required_with' => OfficeText::get('klinika.data_wymagana'),
            'url' => OfficeText::get('bledy.link'),
        ]));
        if ($validator->fails()) {
            return redirect('/biuro/klinika#spotkanie')->withErrors($validator, 'spotkanie')->withInput();
        }
        $data = $validator->validated();
        $schedule->saveNextMeeting(trim((string) ($data['data'] ?? '')), trim((string) ($data['temat'] ?? '')), trim((string) ($data['link'] ?? '')), self::user($request), $request->ip());

        return redirect('/biuro/klinika#spotkanie')->with('biuro_status', OfficeText::get('klinika.spotkanie_zapisane'));
    }

    public function storeEpisode(Request $request, ClinicSchedule $schedule): RedirectResponse
    {
        return $this->saveEpisode($request, $schedule, null, 'nowy');
    }

    public function updateEpisode(Request $request, ClinicSchedule $schedule, ClinicEpisode $episode): RedirectResponse
    {
        return $this->saveEpisode($request, $schedule, $episode, 'odcinek_' . $episode->getKey());
    }

    private function saveEpisode(Request $request, ClinicSchedule $schedule, ?ClinicEpisode $episode, string $bag): RedirectResponse
    {
        $anchor = '/biuro/klinika#' . ($episode === null ? 'nowy-odcinek' : 'odcinek-' . $episode->getKey());
        $validator = Validator::make($request->only('numer', 'tytul', 'data', 'nagranie', 'opublikowany'), [
            'numer' => ['required', 'integer', 'min:0', 'max:999', Rule::unique('clinic_episodes', 'number')->ignore($episode?->getKey())],
            'tytul' => ['required', 'string', 'max:160'],
            'data' => ['required', 'date_format:Y-m-d'],
            'nagranie' => ['nullable', 'string', 'max:300', self::videoRule()],
            'opublikowany' => ['nullable', 'in:1'],
        ], array_merge(ProfileController::messages(), [
            'integer' => OfficeText::get('bledy.liczba'),
            'min' => OfficeText::get('bledy.liczba'),
            'numer.max' => OfficeText::get('bledy.liczba'),
            'unique' => OfficeText::get('klinika.numer_zajety'),
            'date_format' => OfficeText::get('bledy.data'),
        ]));
        if ($validator->fails()) {
            return redirect($anchor)->withErrors($validator, $bag)->withInput();
        }
        $data = $validator->validated();
        $video = trim((string) ($data['nagranie'] ?? ''));
        $saved = $schedule->saveEpisode($episode, [
            'number' => (int) $data['numer'],
            'title' => trim((string) $data['tytul']),
            'held_on' => (string) $data['data'],
            'video_id' => $video === '' ? null : ClinicEpisode::videoIdFrom($video),
            'published' => ($data['opublikowany'] ?? null) === '1',
        ], self::user($request), $request->ip());

        return redirect('/biuro/klinika#odcinek-' . $saved->getKey())->with('biuro_status', OfficeText::get(
            $episode === null ? 'klinika.odcinek_dodany' : 'klinika.odcinek_zapisany',
            ['tytul' => $saved->title],
        ));
    }

    private static function videoRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && trim($value) !== '' && ClinicEpisode::videoIdFrom($value) === null) {
                $fail(OfficeText::get('klinika.nagranie_blad'));
            }
        };
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}

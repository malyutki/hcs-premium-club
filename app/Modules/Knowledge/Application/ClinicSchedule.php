<?php

declare(strict_types=1);

namespace App\Modules\Knowledge\Application;

use App\Modules\Knowledge\Domain\ClinicEpisode;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

// Piątkowa Klinika PNB: najbliższe spotkanie (piątek 10:00, temat, link do transmisji) i archiwum odcinków.
// Każda zmiana Biura trafia do dziennika (plik 02, rozdział 15).
final class ClinicSchedule
{
    public const string TIMEZONE = 'Europe/Warsaw';

    public function __construct(private readonly Settings $settings, private readonly AuditLog $auditLog)
    {
    }

    /** @return array{date: CarbonImmutable, topic: string, link: string, planned: bool} */
    public function nextMeeting(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(self::TIMEZONE);
        $today = $now->setTimezone(self::TIMEZONE)->startOfDay();
        $stored = $this->settings->get('klinika_data');
        $date = is_string($stored) && $stored !== '' ? CarbonImmutable::parse($stored, self::TIMEZONE)->startOfDay() : null;

        // Wpis Biura obowiązuje do dnia spotkania włącznie; potem pokazujemy najbliższy piątek bez tematu i linku.
        if ($date !== null && $date->greaterThanOrEqualTo($today)) {
            return [
                'date' => $date->setTime(10, 0),
                'topic' => (string) $this->settings->get('klinika_temat'),
                'link' => (string) $this->settings->get('klinika_link'),
                'planned' => true,
            ];
        }

        $friday = $today->isFriday() ? $today : $today->next(CarbonImmutable::FRIDAY);

        return ['date' => $friday->setTime(10, 0), 'topic' => '', 'link' => '', 'planned' => false];
    }

    // Dzień ostatniego spotkania (dziś, jeśli jest piątek): domyślna data nowego odcinka, bo nagranie dodaje się do 24 godzin po spotkaniu.
    public function lastMeetingDay(?CarbonImmutable $now = null): CarbonImmutable
    {
        $today = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE)->startOfDay();

        return $today->isFriday() ? $today : $today->previous(CarbonImmutable::FRIDAY);
    }

    public function saveNextMeeting(string $date, string $topic, string $link, OfficeUser $by, ?string $ip): void
    {
        $new = ['klinika_data' => $date === '' ? null : $date, 'klinika_temat' => $topic, 'klinika_link' => $link];
        DB::transaction(function () use ($new, $by, $ip): void {
            $changes = [];
            foreach ($new as $key => $value) {
                $before = $this->settings->get($key);
                if ($before !== $value) {
                    $changes[$key] = ['przed' => $before, 'po' => $value];
                    $this->settings->set($key, $value);
                }
            }
            if ($changes !== []) {
                $this->auditLog->record($by, 'office.clinic_meeting_saved', null, $changes, $ip);
            }
        });
    }

    /** @param array{number: int, title: string, held_on: string, video_id: string|null, published: bool} $data */
    public function saveEpisode(?ClinicEpisode $episode, array $data, OfficeUser $by, ?string $ip): ClinicEpisode
    {
        return DB::transaction(function () use ($episode, $data, $by, $ip): ClinicEpisode {
            $episode ??= new ClinicEpisode();
            $created = ! $episode->exists;
            $episode->fill($data);
            $dirty = $episode->getDirty();
            $episode->forceFill(['updated_by' => $by->getKey()])->save();
            $this->auditLog->record($by, $created ? 'office.clinic_episode_added' : 'office.clinic_episode_updated', $episode, array_map(
                static fn (mixed $value): mixed => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value,
                $dirty,
            ), $ip);

            return $episode;
        });
    }

    public function nextEpisodeNumber(): int
    {
        return ((int) ClinicEpisode::query()->max('number')) + 1;
    }
}

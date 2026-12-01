<?php

declare(strict_types=1);

namespace App\Modules\Knowledge\Domain;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Odcinek archiwum Piątkowej Kliniki PNB.
 *
 * @property int $id
 * @property int $number
 * @property string $title
 * @property \Carbon\CarbonImmutable $held_on
 * @property string|null $video_id
 * @property bool $published
 */
final class ClinicEpisode extends Model
{
    // Identyfikator nagrania YouTube: 11 znaków z alfabetu base64url.
    public const string VIDEO_ID_PATTERN = '/^[A-Za-z0-9_-]{11}$/';

    protected $table = 'clinic_episodes';

    protected $fillable = ['number', 'title', 'held_on', 'video_id', 'published'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'held_on' => 'immutable_date',
            'published' => 'boolean',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeArchive(Builder $query): void
    {
        $query->orderByDesc('held_on')->orderByDesc('number');
    }

    // Adres odtwarzacza w trybie bez śledzenia; ładowany dopiero po kliknięciu (wyjątek od zasady 13 z v1, tylko Panel).
    public function embedUrl(): ?string
    {
        return $this->video_id === null ? null : 'https://www.youtube-nocookie.com/embed/' . $this->video_id;
    }

    // Wyciąga identyfikator nagrania z adresu YouTube (watch, youtu.be, embed, live, shorts) albo z samego identyfikatora.
    public static function videoIdFrom(string $input): ?string
    {
        $input = trim($input);
        if (preg_match(self::VIDEO_ID_PATTERN, $input) === 1) {
            return $input;
        }
        $parts = parse_url($input);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        $candidate = null;
        if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
            $candidate = ltrim($path, '/');
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            if ($path === '/watch') {
                parse_str((string) ($parts['query'] ?? ''), $query);
                $candidate = is_string($query['v'] ?? null) ? $query['v'] : null;
            } elseif (preg_match('#^/(?:embed|live|shorts)/([^/]+)#', $path, $match) === 1) {
                $candidate = $match[1];
            }
        }

        return $candidate !== null && preg_match(self::VIDEO_ID_PATTERN, $candidate) === 1 ? $candidate : null;
    }
}

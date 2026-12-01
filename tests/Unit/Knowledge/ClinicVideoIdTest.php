<?php

declare(strict_types=1);

namespace Tests\Unit\Knowledge;

use App\Modules\Knowledge\Domain\ClinicEpisode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// Biuro wkleja adres nagrania z YouTube; zapisujemy tylko 11-znakowy identyfikator (odtwarzacz youtube-nocookie).
final class ClinicVideoIdTest extends TestCase
{
    /** @return iterable<string, array{string, string|null}> */
    public static function inputs(): iterable
    {
        yield 'sam identyfikator' => ['dQw4w9WgXcQ', 'dQw4w9WgXcQ'];
        yield 'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s', 'dQw4w9WgXcQ'];
        yield 'krótki adres' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'dQw4w9WgXcQ'];
        yield 'embed nocookie' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'];
        yield 'live' => ['https://www.youtube.com/live/dQw4w9WgXcQ', 'dQw4w9WgXcQ'];
        yield 'mobilny' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'];
        yield 'spacje' => ['  https://youtu.be/dQw4w9WgXcQ  ', 'dQw4w9WgXcQ'];
        yield 'inna domena' => ['https://evil.example/watch?v=dQw4w9WgXcQ', null];
        yield 'domena udająca YouTube' => ['https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ', null];
        yield 'javascript' => ['javascript:alert(1)', null];
        yield 'za krótki' => ['https://youtu.be/abc', null];
        yield 'znaki spoza alfabetu' => ['https://youtu.be/dQw4w9WgXc"', null];
        yield 'kanał' => ['https://www.youtube.com/@pronoobiotics', null];
    }

    #[Test]
    #[DataProvider('inputs')]
    public function extracts_only_a_valid_youtube_id(string $input, ?string $expected): void
    {
        self::assertSame($expected, ClinicEpisode::videoIdFrom($input));
    }
}

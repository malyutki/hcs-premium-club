<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Application;

use App\Modules\SharedKernel\Domain\EmailTemplate;
use InvalidArgumentException;

// Szablony e-maili: wiersz w email_templates (edycja w Biurze) nadpisuje tekst domyślny z resources/content/emaile.php.
final class EmailTemplates
{
    public const array PLACEHOLDERS = ['imie', 'kod', 'link', 'powod', 'identyfikator', 'poziom', 'miesiac', 'kwota', 'miejsce', 'punkty', 'punkty_rok', 'brakuje'];

    /** @param array<string, array{label: string, subject: string, body: string}> $defaults */
    public function __construct(private readonly array $defaults)
    {
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->defaults);
    }

    public function label(string $key): string
    {
        return $this->defaultFor($key)['label'];
    }

    /** @return array{subject: string, body: string, overridden: bool} */
    public function get(string $key): array
    {
        $default = $this->defaultFor($key);
        $override = EmailTemplate::query()->find($key);

        return [
            'subject' => $override?->subject ?? $default['subject'],
            'body' => $override?->body ?? $default['body'],
            'overridden' => $override !== null,
        ];
    }

    /** @param array<string, string|int|null> $values wartości znaczników, np. ['imie' => 'Anna', 'link' => '...'] */
    public function render(string $key, array $values = []): RenderedEmail
    {
        $template = $this->get($key);
        $replacements = [];
        foreach (self::PLACEHOLDERS as $placeholder) {
            if (array_key_exists($placeholder, $values)) {
                $replacements['{' . $placeholder . '}'] = (string) $values[$placeholder];
            }
        }

        return new RenderedEmail(
            // Temat to jedna linia: wartość z nową linią nie może dopisać nagłówka.
            subject: str_replace(["\r", "\n"], ' ', strtr($template['subject'], $replacements)),
            body: strtr($template['body'], $replacements),
        );
    }

    public function save(string $key, string $subject, string $body, ?int $updatedBy = null): void
    {
        $this->defaultFor($key);
        EmailTemplate::query()->updateOrCreate(['key' => $key], [
            'subject' => $subject,
            'body' => $body,
            'updated_by' => $updatedBy,
        ]);
    }

    // Powrót do tekstu domyślnego.
    public function reset(string $key): void
    {
        $this->defaultFor($key);
        EmailTemplate::query()->whereKey($key)->delete();
    }

    /** @return array{label: string, subject: string, body: string} */
    private function defaultFor(string $key): array
    {
        return $this->defaults[$key] ?? throw new InvalidArgumentException("Nieznany szablon e-maila: {$key}");
    }
}

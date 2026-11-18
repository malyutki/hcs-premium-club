<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Mail;

use App\Modules\SharedKernel\Application\EmailTemplates;
use App\Modules\SharedKernel\Application\RenderedEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

// E-mail z szablonu (tabela email_templates albo resources/content/emaile.php), zwykły tekst, przez kolejkę po zatwierdzeniu transakcji.
// Treść składa się przy wysyłce, więc obowiązuje tekst szablonu z chwili wysłania.
// E-mail o Partnerze (także powiadomienie Biura o nowym profilu) niesie jego identyfikator w zadaniu kolejki: po nim
// usunięcie danych osoby znajduje jej oczekujące i nieudane e-maile mimo zmiany imienia (PersonData).
final class TemplateMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string|int|null>  $values  wartości znaczników szablonu
     * @param  int|null  $partnerId  Partner, którego dotyczy e-mail (null: e-mail do konta Biura)
     */
    public function __construct(
        public string $templateKey,
        public array $values = [],
        public ?int $partnerId = null,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->rendered()->subject);
    }

    public function content(): Content
    {
        return new Content(text: 'shared::mail.text', with: ['body' => $this->rendered()->body]);
    }

    private function rendered(): RenderedEmail
    {
        return app(EmailTemplates::class)->render($this->templateKey, $this->values);
    }
}

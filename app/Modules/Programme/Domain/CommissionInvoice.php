<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use App\Modules\Partners\Domain\Partner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Faktura prowizyjna Partnera za zamknięty miesiąc (plik 02, rozdział 7): Partner wgrywa PDF, Biuro przyjmuje
 * albo odsyła do poprawy, potem oznacza jako opłaconą.
 *
 * @property int $id
 * @property int|null $partner_id
 * @property string $month
 * @property int $amount_minor
 * @property string $path
 * @property string $original_name
 * @property string $status
 * @property string|null $office_note
 * @property \Carbon\CarbonImmutable $uploaded_at
 * @property \Carbon\CarbonImmutable|null $accepted_at
 * @property \Carbon\CarbonImmutable|null $paid_at
 */
final class CommissionInvoice extends Model
{
    public const string DISK = 'rozliczenia';

    public const string UPLOADED = 'wgrana';
    public const string SENT_BACK = 'do_poprawy';
    public const string ACCEPTED = 'przyjeta';
    public const string PAID = 'oplacona';

    public const array STATUSES = [self::UPLOADED, self::SENT_BACK, self::ACCEPTED, self::PAID];

    protected $table = 'commission_invoices';

    protected $fillable = ['partner_id', 'partner_month_id', 'month', 'amount_minor', 'path', 'original_name', 'status', 'office_note', 'uploaded_at'];

    protected function casts(): array
    {
        return [
            'partner_id' => 'integer',
            'amount_minor' => 'integer',
            'uploaded_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    // Partner może wgrać nowy plik, dopóki Biuro nie przyjęło faktury.
    public function replaceable(): bool
    {
        return in_array($this->status, [self::UPLOADED, self::SENT_BACK], true);
    }

    // Wersja pliku (losowa nazwa nadana przy wgraniu): formularze Biura podają ją z powrotem przy decyzji.
    public function revision(): string
    {
        return basename((string) $this->path, '.pdf');
    }

    // Przyjęta faktura dopisuje cashback miesiąca do salda (plan etapu C, sekcja 7).
    public function accepted(): bool
    {
        return in_array($this->status, [self::ACCEPTED, self::PAID], true);
    }
}

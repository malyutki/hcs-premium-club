<?php

declare(strict_types=1);

namespace App\Modules\Partners\Domain;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PartnerBilling extends Model
{
    protected $table = 'partner_billing';

    protected $fillable = [
        'nip',
        'nazwa_firmy',
        'adres_faktury',
        'adres_wysylki',
    ];

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use Illuminate\Database\Eloquent\Model;

/**
 * Wpis historii poziomu Partnera (plik 02, rozdział 6): każda zmiana, automatyczna i ręczna, z powodem.
 *
 * @property int|null $partner_id
 * @property string $month
 * @property string $from_level
 * @property string $to_level
 * @property bool $protected
 * @property string $source
 * @property string $reason
 */
final class LevelChange extends Model
{
    public const ?string UPDATED_AT = null;

    protected $table = 'level_history';

    protected $fillable = ['partner_id', 'month', 'from_level', 'to_level', 'protected', 'source', 'reason', 'actor_id'];

    protected function casts(): array
    {
        return ['protected' => 'boolean', 'created_at' => 'immutable_datetime'];
    }
}

<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TimeOffAllowanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person's vacation and sick days for one year. Blank means not set.
 *
 * @property int $id
 * @property int $user_id
 * @property int $year
 * @property ?string $vacation_days
 * @property ?string $sick_days
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['user_id', 'year', 'vacation_days', 'sick_days'])]
class TimeOffAllowance extends Model
{
    /** @use HasFactory<TimeOffAllowanceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'vacation_days' => 'decimal:2',
            'sick_days' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use App\Enums\AlertFrequency;
use Database\Factories\SavedSearchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $name
 * @property array<array-key, mixed> $criteria
 * @property AlertFrequency $alert_frequency
 * @property bool $alerts_available
 * @property Carbon|null $last_alert_sent_at
 * @property Carbon|null $next_alert_at
 * @property Carbon|null $created_at
 * @property-read User $user
 */
class SavedSearch extends Model
{
    /** @use HasFactory<SavedSearchFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $attributes = [
        'alerts_available' => false,
    ];

    protected $fillable = [
        'name',
        'criteria',
        'alert_frequency',
        'last_alert_sent_at',
        'next_alert_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (SavedSearch $savedSearch): void {
            $savedSearch->created_at ??= $savedSearch->freshTimestamp();
            $savedSearch->last_alert_sent_at ??= $savedSearch->created_at;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'criteria' => 'array',
            'alert_frequency' => AlertFrequency::class,
            'alerts_available' => 'boolean',
            'last_alert_sent_at' => 'datetime',
            'next_alert_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

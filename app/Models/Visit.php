<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visit extends Model
{
    use HasFactory;

    public const CHECKIN_COOLDOWN_MINUTES = 3;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'visit_date',
        'purpose',
        'notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
        ];
    }

    /**
     * User who made the visit.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * Scope visits by date range.
     */
    public function scopeDateRange(Builder $query, ?string $startDate, ?string $endDate): Builder
    {
        if ($startDate) {
            $query->whereDate('visit_date', '>=', $startDate);
        }

        if ($endDate) {
            $query->whereDate('visit_date', '<=', $endDate);
        }

        return $query;
    }

    /**
     * Return human-readable remaining cooldown text if user checked in within cooldown window.
     */
    public static function cooldownRemainingText(int $userId, int $minutes = self::CHECKIN_COOLDOWN_MINUTES): ?string
    {
        $recentVisit = static::where('user_id', $userId)
            ->where('created_at', '>', now()->subMinutes($minutes))
            ->latest('created_at')
            ->first();

        if (! $recentVisit) {
            return null;
        }

        $waitSeconds = (int) now()->diffInSeconds($recentVisit->created_at->copy()->addMinutes($minutes), false);
        if ($waitSeconds <= 0) {
            return null;
        }

        if ($waitSeconds >= 60) {
            $waitMinutes = (int) ceil($waitSeconds / 60);

            return "{$waitMinutes} menit";
        }

        return "{$waitSeconds} detik";
    }
}

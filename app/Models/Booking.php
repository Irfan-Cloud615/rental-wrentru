<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    use HasFactory;

    /** Sama seperti Car::ACTIVE_BOOKING_STATUSES, dipakai untuk cek benturan jadwal. */
    public const ACTIVE_STATUSES = ['pending_payment', 'waiting_verification', 'confirmed'];

    protected $fillable = [
        'user_id',
        'car_id',
        'booking_code',
        'pickup_location',
        'dropoff_location',
        'start_time',
        'end_time',
        'status',
        'total_price',
        'customer_note',
        'expires_at',
    ];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'expires_at' => 'datetime',
        'total_price' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * Hitung jumlah hari sewa (dibulatkan ke atas per 24 jam, minimal 1 hari).
     */
    public static function calculateDurationDays(CarbonInterface $startTime, CarbonInterface $endTime): int
    {
        return max(1, (int) ceil($startTime->diffInMinutes($endTime) / 1440));
    }

    /**
     * Cek apakah mobil sudah dibooking pada rentang waktu yang beririsan.
     */
    public static function hasActiveOverlap(
        int $carId,
        CarbonInterface $startTime,
        CarbonInterface $endTime,
        ?int $ignoreBookingId = null
    ): bool {
        return static::query()
            ->where('car_id', $carId)
            ->when($ignoreBookingId !== null, fn($q) => $q->whereKeyNot($ignoreBookingId))
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->where(function ($q) {
                $q->where('status', '!=', 'pending_payment')
                    ->orWhereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->exists();
    }

    /**
     * Booking dianggap lunas jika sudah ada pembayaran berstatus completed.
     */
    public function isPaid(): bool
    {
        return $this->payments()->whereIn('status', Payment::PAID_STATUSES)->exists();
    }
}

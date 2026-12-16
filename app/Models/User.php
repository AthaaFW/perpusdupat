<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nis_nip',
        'name',
        'email',
        'password',
        'role',
        'phone',
        'kelas',
        'angkatan',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Check if user is a librarian (pustakawan).
     */
    public function isPustakawan(): bool
    {
        return $this->role === 'pustakawan';
    }

    /**
     * Check if user is a student (murid).
     */
    public function isMurid(): bool
    {
        return $this->role === 'murid';
    }

    /**
     * Check if student account is marked as graduated (lulus/alumni).
     */
    public function isLulus(): bool
    {
        return $this->role === 'murid' && $this->status === 'lulus';
    }

    /**
     * Build a WhatsApp chat URL from the user's phone number.
     */
    public function whatsappUrl(?string $message = null): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->phone);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        $url = 'https://wa.me/'.$digits;

        if ($message !== null && $message !== '') {
            $url .= '?text='.rawurlencode($message);
        }

        return $url;
    }

    /**
     * Visits relationship.
     */
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    /**
     * Loans relationship.
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * Loan receipts relationship.
     */
    public function loanReceipts(): HasMany
    {
        return $this->hasMany(LoanReceipt::class);
    }

    /**
     * Check if user has active or unfinished loans (pending, approved, borrowed, or overdue).
     */
    public function hasUnfinishedLoans(): bool
    {
        LoanReceipt::cancelExpiredPendingReceipts();

        return $this->loanReceipts()
            ->whereIn('status', [LoanReceipt::STATUS_PENDING, LoanReceipt::STATUS_APPROVED])
            ->whereHas('loans', function ($q) {
                $q->whereIn('status', ['menunggu_persetujuan', 'dipinjam', 'terlambat']);
            })
            ->exists()
            || $this->loans()
                ->whereIn('status', ['menunggu_persetujuan', 'dipinjam', 'terlambat'])
                ->exists();
    }
}

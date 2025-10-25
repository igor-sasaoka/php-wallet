<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Account extends Model
{
    /** @use HasFactory<\Database\Factories\AccountFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'account_type',
        'status',
    ];

    /**
     * The attributes that should be guarded from mass assignment.
     *
     * @var list<string>
     */
    protected $guarded = [
        'balance',
        'account_number',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'balance' => 'integer',
        ];
    }

    /**
     * Boot method to generate account number on creation.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($account) {
            if (empty($account->account_number)) {
                $account->account_number = $account->generateAccountNumber();
            }
        });
    }

    /**
     * Generate a unique account number.
     */
    protected function generateAccountNumber(): string
    {
        if ($this->account_type === 'system') {
            return 'SYSTEM_000000';
        }

        do {
            $number = 'USER_' . str_pad(
                (string) random_int(1, 999999),
                6,
                '0',
                STR_PAD_LEFT
            );
        } while (self::where('account_number', $number)->exists());

        return $number;
    }

    /**
     * Get the user that owns the account.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get all ledger entries for this account.
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * Get the balance in reais (BRL).
     *
     * @return float
     */
    public function getBalanceInReaisAttribute(): float
    {
        return $this->balance / 100;
    }

    /**
     * Set the balance from reais (BRL).
     *
     * @param float $value
     * @return void
     */
    public function setBalanceInReaisAttribute(float $value): void
    {
        $this->balance = (int) ($value * 100);
    }

    /**
     * Get the formatted balance as Brazilian currency.
     *
     * @return string
     */
    public function getFormattedBalanceAttribute(): string
    {
        return 'R$ ' . number_format($this->balance / 100, 2, ',', '.');
    }

    /**
     * Check if account is active.
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Check if account is a system account.
     */
    public function isSystemAccount(): bool
    {
        return $this->account_type === 'system';
    }
}
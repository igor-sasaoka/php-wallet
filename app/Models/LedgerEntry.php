<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'transaction_id',
        'account_id',
        'amount',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Get the transaction this entry belongs to.
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'transaction_id');
    }

    /**
     * Get the account this entry belongs to.
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Check if this entry is a debit (positive amount).
     */
    public function isDebit(): bool
    {
        return $this->amount > 0;
    }

    /**
     * Check if this entry is a credit (negative amount).
     */
    public function isCredit(): bool
    {
        return $this->amount < 0;
    }

    /**
     * Get the absolute amount value.
     */
    public function getAbsoluteAmountAttribute(): int
    {
        return abs($this->amount);
    }
}

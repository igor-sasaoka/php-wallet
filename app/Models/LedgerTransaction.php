<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerTransaction extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'metadata',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Get all ledger entries for this transaction.
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'transaction_id');
    }

    /**
     * Check if this transaction is balanced (sum of entries = 0).
     */
    public function isBalanced(): bool
    {
        return $this->entries()->sum('amount') === 0;
    }

    /**
     * Get the total amount involved in this transaction (absolute value).
     */
    public function getAmountAttribute(): int
    {
        return abs($this->entries()->max('amount') ?? 0);
    }
}

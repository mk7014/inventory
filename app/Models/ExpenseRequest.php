<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ExpenseRequest extends Model
{
    /** Statuses that still allow settlement lines to be logged. */
    public const OPEN_STATUSES = ['approved'];

    protected $fillable = [
        'request_number',
        'employee_id',
        'purpose',
        'status',
        'total_amount',
        'approved_amount',
        'settled_amount',
        'returned_amount',
        'admin_note',
        'needed_by',
        'requested_at',
        'reviewed_at',
        'reviewed_by',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'total_amount'    => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'settled_amount'  => 'decimal:2',
            'returned_amount' => 'decimal:2',
            'needed_by'       => 'date',
            'requested_at'    => 'datetime',
            'reviewed_at'     => 'datetime',
            'settled_at'      => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** The estimated lines the employee asked for. */
    public function items(): HasMany
    {
        return $this->hasMany(ExpenseRequestItem::class);
    }

    /** The actual expenses logged against this advance (the settlement). */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** Advance credit on approval, and the unused-cash debit on return. */
    public function transactions(): MorphMany
    {
        return $this->morphMany(BalanceTransaction::class, 'reference');
    }

    /** Advance money not yet accounted for — what still has to be spent or returned. */
    public function unsettledAmount(): float
    {
        return round(max(0, (float) $this->approved_amount - (float) $this->settled_amount - (float) $this->returned_amount), 2);
    }

    /** Spent above the approved advance (paid out of the employee's own wallet balance). */
    public function overspentAmount(): float
    {
        return round(max(0, (float) $this->settled_amount + (float) $this->returned_amount - (float) $this->approved_amount), 2);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }
}

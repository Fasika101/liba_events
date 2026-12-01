<?php

namespace App\Models;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'title',
        'description',
        'price',
        'currency',
        'start_at',
        'end_at',
        'held_at',
        'capacity',
        'status',
        'is_public',
        'photo_path',
    ];

    protected $casts = [
        'price'     => 'decimal:2',
        'capacity'  => 'integer',
        'start_at'  => 'datetime',
        'end_at'    => 'datetime',
        'held_at'   => 'datetime',
        'is_public' => 'boolean',
    ];

    /**
     * An event is "full" only when a positive capacity is set
     * AND tickets sold have reached (or exceeded) that limit.
     */
    public function getIsFullAttribute(): bool
    {
        return $this->capacity > 0
            && ($this->tickets_count ?? $this->tickets()->count()) >= $this->capacity;
    }

    public function getSpotsLeftAttribute(): ?int
    {
        if ($this->capacity <= 0 || $this->capacity === null) return null;
        return max(0, $this->capacity - ($this->tickets_count ?? $this->tickets()->count()));
    }

    /**
     * Actual gathering / event day shown to the public and printed on tickets.
     * Falls back for older rows that only had a sales window.
     */
    public function heldAt(): ?\Illuminate\Support\Carbon
    {
        return $this->held_at ?? $this->end_at ?? $this->start_at;
    }

    /**
     * Last calendar day tickets may be sold online (end of that day).
     */
    public function salesClosesAt(): ?\Illuminate\Support\Carbon
    {
        return $this->end_at ?? $this->start_at;
    }

    /**
     * Ticket sales have closed (past the end of the last selling day).
     */
    public function isExpired(): bool
    {
        $closes = $this->salesClosesAt();

        return $closes !== null && $closes->copy()->endOfDay()->isPast();
    }

    /**
     * Online sales window has not started yet (before first selling day).
     */
    public function isSalesNotYetOpen(): bool
    {
        if (! $this->start_at || $this->isExpired()) {
            return false;
        }

        return now()->lt($this->start_at->copy()->startOfDay());
    }

    /**
     * Agents-only events are hidden from Mini App / online purchase.
     * Agents can still sell them from the agent portal.
     */
    public function isAgentsOnly(): bool
    {
        return ! (bool) $this->is_public;
    }

    /**
     * Sales window is open (dates + active). Does not consider public visibility.
     */
    public function isSalesOpen(): bool
    {
        return $this->status === 'active'
            && ! $this->isExpired()
            && ! $this->isSalesNotYetOpen();
    }

    /**
     * Tickets can be purchased online in the Mini App right now.
     */
    public function isAvailableOnline(): bool
    {
        return (bool) $this->is_public && $this->isSalesOpen();
    }

    /**
     * Whole days remaining until sales close (0 = last day).
     */
    public function daysUntilSalesClose(): ?int
    {
        $closes = $this->salesClosesAt();
        if ($closes === null || $this->isExpired()) {
            return null;
        }

        $days = (int) now()->startOfDay()->diffInDays($closes->copy()->startOfDay(), false);

        return max(0, $days);
    }

    /**
     * Show Mini App urgency when 5 or fewer days remain in the sales window.
     */
    public function shouldShowSalesClosingCountdown(): bool
    {
        if (! $this->isAvailableOnline()) {
            return false;
        }

        $days = $this->daysUntilSalesClose();

        return $days !== null && $days <= 5;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    public function scopePubliclyListed($query)
    {
        return $query->where('status', 'active')
            ->where('is_public', true)
            ->whereHas('company', fn ($q) => $q->publicMarketplace());
    }

    public function scopeUpcoming($query)
    {
        return $query->where(function ($q) {
            $q->where('end_at', '>=', now())
                ->orWhere(function ($q2) {
                    $q2->whereNull('end_at')->where('start_at', '>=', now()->subDay());
                })
                // Still list events that started but have not ended (or have no end date yet).
                ->orWhere(function ($q3) {
                    $q3->where('start_at', '<=', now())
                        ->where(function ($q4) {
                            $q4->whereNull('end_at')->orWhere('end_at', '>=', now());
                        });
                });
        });
    }
}

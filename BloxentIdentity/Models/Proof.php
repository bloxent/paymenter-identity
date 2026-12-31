<?php

namespace Paymenter\Extensions\Others\BloxentIdentity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person and one check. Answers and papers are here only until somebody has decided. */
class Proof extends Model
{
    public const array STATES = ['open' => 'Not sent yet', 'waiting' => 'Waits for you', 'again' => 'Has to be sent again', 'accepted' => 'Accepted', 'refused' => 'Not accepted'];

    protected $table = 'ext_bxidentity_proofs';

    protected $guarded = [];

    protected $attributes = ['state' => 'open', 'told' => 0];

    protected $hidden = ['answers', 'kept', 'outside'];

    protected $casts = ['answers' => 'encrypted:array', 'kept' => 'encrypted:array', 'log' => 'array', 'sent_at' => 'datetime', 'until' => 'datetime', 'told_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(Check::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(File::class)->orderBy('ask');
    }

    public function isGood(): bool
    {
        return $this->state === 'accepted' && (! $this->until || $this->until->isFuture());
    }

    /** The person can send something now. */
    public function isOpen(): bool
    {
        return in_array($this->state, ['open', 'again'], true) || ($this->state === 'accepted' && $this->until?->lt(now()->addDays(30)));
    }
}

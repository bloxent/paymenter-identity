<?php

namespace Paymenter\Extensions\Others\BloxentIdentity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Link extends Model
{
    protected $table = 'ext_bxidentity_links';

    protected $guarded = [];

    protected $casts = ['last_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function door(): BelongsTo
    {
        return $this->belongsTo(Door::class);
    }
}

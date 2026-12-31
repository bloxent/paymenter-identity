<?php

namespace Paymenter\Extensions\Others\BloxentIdentity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class File extends Model
{
    protected $table = 'ext_bxidentity_files';

    protected $guarded = [];

    public function proof(): BelongsTo
    {
        return $this->belongsTo(Proof::class);
    }
}

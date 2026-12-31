<?php

namespace Paymenter\Extensions\Others\BloxentIdentity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What is asked for, and from whom. */
class Check extends Model
{
    /** Kinds of things somebody can be asked for. The first ones are pictures or files. */
    public const array FILES = ['front' => 'Front of a document', 'back' => 'Back of a document', 'selfie' => 'Picture of the person', 'place' => 'Proof of the address', 'paper' => 'Paper of a company', 'file' => 'Another file'];

    public const array WORDS = ['born' => 'Day of birth', 'text' => 'A line of text', 'long' => 'Several lines of text', 'yes' => 'Something to agree to'];

    protected $table = 'ext_bxidentity_checks';

    protected $guarded = [];

    protected $casts = ['asks' => 'array', 'products' => 'array', 'countries' => 'array', 'fresh' => 'boolean', 'on' => 'boolean', 'sum' => 'float'];

    public function proofs(): HasMany
    {
        return $this->hasMany(Proof::class);
    }
}

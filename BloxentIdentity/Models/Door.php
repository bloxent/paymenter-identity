<?php

namespace Paymenter\Extensions\Others\BloxentIdentity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Where a company keeps its accounts: Entra, Keycloak, authentik, Okta, Google and everything else that speaks OpenID Connect. */
class Door extends Model
{
    protected $table = 'ext_bxidentity_doors';

    protected $guarded = [];

    protected $hidden = ['secret'];

    protected $casts = ['secret' => 'encrypted', 'domains' => 'array', 'roles' => 'array', 'trust' => 'boolean', 'makes' => 'boolean', 'only' => 'boolean', 'second' => 'boolean', 'on' => 'boolean'];

    public function links(): HasMany
    {
        return $this->hasMany(Link::class);
    }

    public function covers(?string $email): bool
    {
        $at = strrpos((string) $email, '@');

        return $at !== false && in_array(mb_strtolower(substr($email, $at + 1)), $this->domains ?? [], true);
    }
}

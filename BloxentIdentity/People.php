<?php

namespace Paymenter\Extensions\Others\BloxentIdentity;

use App\Models\Role;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Door;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Link;

/** Which account of the shop belongs to which account of a company. */
final class People
{
    /** @param  array<string, mixed>  $claims */
    public static function find(Door $door, array $claims, ?User $here = null): User
    {
        $email = mb_strtolower(trim(is_string($claims['email'] ?? null) ? $claims['email'] : ''));
        $sure = $door->trust || in_array($claims['email_verified'] ?? false, [true, 'true', 1, '1'], true);
        if ($door->domains && ! ($sure && $door->covers($email))) {
            throw new Refused('door_domain');
        }

        return DB::transaction(function () use ($door, $claims, $here, $email, $sure): User {
            $link = Link::where(['door_id' => $door->id, 'sub' => $claims['sub']])->lockForUpdate()->first();
            if ($link && $here && $link->user_id !== $here->id) {
                throw new Refused('door_other');
            }
            $user = $link?->user ?? $here;
            if (! $user) {
                if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                    throw new Refused('door_email');
                }
                $user = User::where('email', $email)->first();
                // An address alone opens an account only when the provider has checked it. For the team its domain has to be named, too.
                if ($user && (! $sure || ($user->role_id && ! $door->covers($email)))) {
                    throw new Refused('door_first');
                }
                if (! $user) {
                    if (! $door->makes) {
                        throw new Refused('door_nobody');
                    }
                    $user = self::make($claims, $email, $sure);
                }
            }
            if (! $link && Link::where(['door_id' => $door->id, 'user_id' => $user->id])->exists()) {
                throw new Refused('door_other');
            }
            $link ??= new Link(['door_id' => $door->id, 'sub' => $claims['sub'], 'user_id' => $user->id]);
            $link->fill(['email' => $email ? mb_substr($email, 0, 190) : null, 'last_at' => now()]);
            self::role($door, $claims, $user, $link);
            $link->save();

            return $user;
        });
    }

    /** @param  array<string, mixed>  $claims */
    private static function make(array $claims, string $email, bool $sure): User
    {
        $text = fn (string $key): string => mb_substr(trim(strip_tags(is_string($claims[$key] ?? null) ? $claims[$key] : '')), 0, 100);
        $parts = preg_split('/\s+/u', $text('name'), 2) ?: [];
        $user = new User;
        $user->forceFill(['first_name' => $text('given_name') ?: ($parts[0] ?? '') ?: Str::before($email, '@'), 'last_name' => $text('family_name') ?: ($parts[1] ?? ''), 'email' => $email, 'password' => bcrypt(Str::random(60)), 'email_verified_at' => $sure ? now() : null])->save();

        return $user;
    }

    /** A role that came from a group goes with the group. One that somebody gave by hand is never touched. */
    private static function role(Door $door, array $claims, User $user, Link $link): void
    {
        if (! $door->claim || ! $door->roles) {
            return;
        }
        $groups = array_map(strval(...), array_filter((array) data_get($claims, $door->claim, []), is_scalar(...)));
        $role = null;
        foreach ($door->roles as $one) {
            if (in_array((string) $one['group'], $groups, true) && Role::whereKey($one['role'])->exists()) {
                $role = (int) $one['role'];
                break;
            }
        }
        if ($user->role_id && (int) $user->role_id !== (int) $link->role) {
            return;
        }
        if ((int) $user->role_id !== (int) $role) {
            $user->forceFill(['role_id' => $role])->save();
        }
        $link->role = $role;
    }

    /** The door somebody has to take, when their company wants it so. */
    public static function must(User $user): ?Door
    {
        return Door::where(['on' => true, 'only' => true])->get()->first(fn (Door $door): bool => $door->covers($user->email));
    }

    /** Somebody has signed in. With a password only, where the company does not want that, it ends here. */
    public static function came(User $user): void
    {
        if (! Session::isStarted() || (int) Session::pull('bxidentity-through') === $user->id || ! $door = self::must($user)) {
            return;
        }
        UserSession::where('ulid', Session::pull('user_session'))->delete();
        Cookie::unqueue('paymenter_remember');
        Auth::logout();
        $say = __('bxidentity::t.door_must', ['name' => $door->name]);
        throw ValidationException::withMessages(['email' => $say, 'code' => $say]);
    }
}

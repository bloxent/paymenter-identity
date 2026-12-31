<?php

namespace Paymenter\Extensions\Others\BloxentIdentity;

use App\Classes\Cart;
use App\Exceptions\DisplayException;
use App\Helpers\NotificationHelper;
use App\Jobs\Server\CreateJob;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Check;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Proof;
use Throwable;

/** Who has to show what, when, and what follows from it. */
final class Checks
{
    /** Days after which papers go, even when nobody has decided. */
    public static int $most = 30;

    /** Checks that apply to this person now and are not done.
     *
     * @param  array<int, int>  $products
     * @return Collection<int, Check>
     */
    public static function needed(User $user, string $moment, array $products, float $sum = 0, ?int $service = null): Collection
    {
        $checks = Check::where(['on' => true, 'moment' => $moment])->where('who', '!=', 'hand')->orderBy('id')->get();
        if ($checks->isEmpty()) {
            return $checks;
        }
        $done = Proof::where('user_id', $user->id)->get()->filter->isGood()->pluck('check_id')->all();
        $country = null;
        $fresh = null;

        return $checks->filter(function (Check $check) use ($user, $products, $sum, $service, $done, &$country, &$fresh): bool {
            if (in_array($check->id, $done, true) || ($check->who === 'products' && ! array_intersect($check->products ?? [], $products)) || ($check->sum && $sum < $check->sum)) {
                return false;
            }
            if ($check->countries) {
                $country ??= self::country($user);
                if ($country !== '' && ! in_array($country, $check->countries, true)) {
                    return false;
                }
            }
            if ($check->fresh) {
                $fresh ??= ! Service::where('user_id', $user->id)->whereIn('status', ['active', 'suspended'])->when($service, fn ($all) => $all->where('id', '<', $service))->whereNotIn('id', DB::table('ext_bxidentity_waits')->where('passed', false)->select('service_id'))->exists();

                return $fresh;
            }

            return true;
        })->values();
    }

    /** The two letters of the country in the account, or nothing. */
    public static function country(User $user): string
    {
        $is = trim((string) $user->properties()->where('key', 'country')->value('value'));
        $all = (array) config('app.countries');

        if ($is === '') {
            return '';
        }

        return isset($all[strtoupper($is)]) ? strtoupper($is) : (string) (array_search($is, $all, true) ?: '');
    }

    /** What the cart needs before it can be ordered. */
    public static function forCart(User $user): Collection
    {
        $items = Cart::items();

        return self::needed($user, 'order', $items->pluck('product_id')->map(intval(...))->unique()->all(), (float) $items->sum(fn ($item): float => (float) $item->price->price * (int) $item->quantity));
    }

    /** Somebody orders for themself. What stops here has cost nobody anything yet. */
    public static function orders(Order $order): void
    {
        $user = Auth::user();
        if (! $user || $user->id !== (int) $order->user_id || $user->role_id || request()->is('admin/*', 'api/*')) {
            return;
        }
        $needed = self::forCart($user);
        if ($needed->isEmpty()) {
            return;
        }
        $names = $needed->pluck('name')->join(', ');
        // The order is taken back with everything written until then, so this is written after it.
        app()->terminating(fn () => $needed->each(fn (Check $check) => self::want($user, $check, false)));
        $no = Proof::where(['user_id' => $user->id, 'state' => 'refused'])->whereIn('check_id', $needed->pluck('id'))->exists();
        throw new DisplayException(__($no ? 'bxidentity::t.no' : 'bxidentity::t.first', ['what' => $names]));
    }

    /** True when the server of a paid service has to wait. */
    public static function holds(Service $service, bool $tell): bool
    {
        $user = $service->user;
        if (! $user || $user->role_id || DB::table('ext_bxidentity_waits')->where(['service_id' => $service->id, 'passed' => true])->exists()) {
            return false;
        }
        $needed = self::needed($user, 'start', [(int) $service->product_id], (float) $service->price * (int) $service->quantity, $service->id);
        if ($needed->isEmpty()) {
            return false;
        }
        DB::table('ext_bxidentity_waits')->insertOrIgnore(['service_id' => $service->id, 'tell' => $tell, 'at' => now()]);
        $needed->each(fn (Check $check) => self::want($user, $check));

        return true;
    }

    /** Servers that waited for this person start, when nothing is missing any more. */
    public static function release(User $user): int
    {
        $many = 0;
        foreach (DB::table('ext_bxidentity_waits')->join('services', 'services.id', '=', 'service_id')->where(['user_id' => $user->id, 'passed' => false])->orderBy('service_id')->pluck('service_id') as $id) {
            $service = Service::find($id);
            if (self::needed($user, 'start', [(int) $service->product_id], (float) $service->price * (int) $service->quantity, $service->id)->isEmpty()) {
                $many += (int) self::start($service);
            }
        }

        return $many;
    }

    /** Lets one server start, whatever is still missing. */
    public static function start(Service $service): bool
    {
        $wait = DB::table('ext_bxidentity_waits')->where('service_id', $service->id)->first();
        // Only the one who turns the line over starts the server, so it never starts twice.
        if (! $wait || $service->status !== Service::STATUS_ACTIVE || ! DB::table('ext_bxidentity_waits')->where(['service_id' => $service->id, 'passed' => false])->update(['passed' => true])) {
            return false;
        }
        CreateJob::dispatch($service, (bool) $wait->tell)->afterCommit();

        return true;
    }

    /** Asks somebody for something. An accepted one that is still good stays. */
    public static function want(User $user, Check $check, bool $tell = true, bool $anew = false): Proof
    {
        $proof = Proof::firstOrCreate(['user_id' => $user->id, 'check_id' => $check->id]);
        if (! $proof->wasRecentlyCreated && ! $anew && ($proof->isGood() || in_array($proof->state, ['open', 'waiting', 'again', 'refused'], true))) {
            return $proof;
        }
        if ($proof->state !== 'waiting') {
            $proof->update(['state' => 'open', 'text' => null, 'until' => null, 'told' => 0, 'told_at' => now()]);
        }
        $tell && self::tell($proof, 'wanted');

        return $proof;
    }

    public static function tell(Proof $proof, string $what): void
    {
        try {
            NotificationHelper::sendNotification("bxidentity_$what", ['name' => $proof->user->first_name ?: $proof->user->name, 'check' => $proof->check->name, 'text' => (string) $proof->text, 'day' => $proof->until?->format('j F Y') ?? '', 'link' => route('bxidentity.mine')], $proof->user);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Takes what somebody sends. Everything is read before anything is kept.
     *
     * @param  array<int, mixed>  $words
     * @param  array<int, mixed>  $files
     */
    public static function hand(Proof $proof, array $words, array $files): void
    {
        if (! $proof->isOpen() || $proof->check->way !== 'own') {
            throw new Refused('not_open');
        }
        $answers = $papers = [];
        foreach ($proof->check->asks as $at => $ask) {
            if (isset(Check::FILES[$ask['kind']])) {
                $file = $files[$at] ?? null;
                if ($file instanceof UploadedFile) {
                    $papers[$at] = Papers::read($file);
                } elseif ($ask['needed'] ?? true) {
                    throw new Refused('missing');
                }

                continue;
            }
            $word = is_scalar($words[$at] ?? null) ? trim((string) $words[$at]) : '';
            if ($word === '') {
                if ($ask['needed'] ?? true) {
                    throw new Refused('missing');
                }

                continue;
            }
            if (! mb_check_encoding($word, 'UTF-8') || mb_strlen($word) > ($ask['kind'] === 'long' ? 2000 : 190)) {
                throw new Refused('too_long');
            }
            if ($ask['kind'] === 'born') {
                $old = self::age($word);
                if ($old === null) {
                    throw new Refused('born_wrong');
                }
                if ($proof->check->age && $old < $proof->check->age) {
                    throw new Refused('too_young');
                }
            }
            $answers[$at] = $ask['kind'] === 'yes' ? now()->toDateTimeString() : $word;
        }
        $made = [];
        try {
            DB::transaction(function () use ($proof, $answers, $papers, &$made): void {
                // Two at the same time, by phone and by computer: the first one counts.
                $now = Proof::whereKey($proof->id)->lockForUpdate()->first();
                if (! $now?->isOpen()) {
                    throw new Refused('not_open');
                }
                Papers::drop($now);
                foreach ($papers as $at => [$mime, $bytes]) {
                    $made[] = Papers::keep($now, $at, $mime, $bytes)->path;
                }
                $now->update(['state' => 'waiting', 'answers' => $answers, 'text' => null, 'sent_at' => now(), 'log' => [...($now->log ?? []), ['what' => 'sent', 'at' => now()->toDateTimeString()]]]);
            });
        } catch (Throwable $e) {
            array_map(Papers::burn(...), $made);
            throw $e;
        }
        $proof->refresh();
        NotificationHelper::sendSystemEmailNotification('Papers wait for you', '<p>'.e($proof->user->email).' sent something for '.e($proof->check->name).'. <a href="'.e(url('/admin/bloxent-identity?one='.$proof->id)).'">Look at it</a></p>');
    }

    /** Full years since a day like 2001-05-30, or null when there is no such day. */
    public static function age(string $day): ?int
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $is) || ! checkdate((int) $is[2], (int) $is[3], (int) $is[1])) {
            return null;
        }
        $born = Carbon::create((int) $is[1], (int) $is[2], (int) $is[3]);

        return $born->isFuture() || $born->year < 1900 ? null : (int) $born->diffInYears(today());
    }

    /** Somebody has looked. From here on the papers and answers are gone, only what the owner wants to keep stays. */
    public static function decide(Proof $proof, string $how, ?User $by = null, ?string $text = null, ?string $source = null): void
    {
        $text = mb_substr(trim((string) $text), 0, 1000);
        if (! in_array($how, ['accepted', 'again', 'refused'], true) || ($how === 'again' && $text === '')) {
            throw new Refused('Tell the customer what is missing.');
        }
        DB::transaction(function () use ($proof, $how, $by, $text, $source): void {
            $now = Proof::whereKey($proof->id)->lockForUpdate()->firstOrFail();
            if ($now->state === $how || ($now->state !== 'waiting' && $how === 'again')) {
                throw new Refused('Somebody has decided this already.');
            }
            $check = $now->check;
            $kept = $now->kept ?? [];
            if ($how === 'accepted' && $now->answers) {
                $kept = [];
                foreach ($check->asks as $at => $ask) {
                    if (($ask['keep'] ?? false) && isset($now->answers[$at])) {
                        $kept[$ask['label']] = $now->answers[$at];
                    }
                    if ($ask['kind'] === 'born' && $check->age && isset($now->answers[$at])) {
                        $kept['Old enough'] = "$check->age or older";
                    }
                }
            }
            Papers::drop($now);
            $now->update(['state' => $how, 'answers' => null, 'kept' => $kept ?: null, 'text' => $text ?: null, 'outside' => null, 'told' => 0, 'told_at' => now(),
                'until' => $how === 'accepted' && $check->days ? now()->addDays($check->days) : null,
                'log' => [...($now->log ?? []), array_filter(['what' => $how, 'at' => now()->toDateTimeString(), 'by' => $source ?? $by?->name, 'text' => $text])]]);
        });
        $proof->refresh();
        self::tell($proof, $how);
        $how === 'accepted' && self::release($proof->user);
    }

    /** Once a day: who forgot, what ends soon, and papers that lie here too long. */
    public static function daily(): void
    {
        foreach (Proof::with('user', 'check')->whereIn('state', ['open', 'again'])->where('told', '<', 2)->where('told_at', '<', now()->subDays(3))->whereHas('check', fn ($all) => $all->where('on', true))->lazyById(100) as $proof) {
            $proof->update(['told' => $proof->told + 1, 'told_at' => now()]);
            self::tell($proof, 'wanted');
        }
        foreach (Proof::with('user', 'check')->where(['state' => 'accepted', 'told' => 0])->whereBetween('until', [now(), now()->addDays(14)])->whereHas('check', fn ($all) => $all->where('on', true))->lazyById(100) as $proof) {
            $proof->update(['told' => 1]);
            self::tell($proof, 'ends');
        }
        foreach (Proof::where('state', 'waiting')->where('sent_at', '<', now()->subDays(self::$most))->lazyById(100) as $proof) {
            Papers::drop($proof);
            $proof->update(['state' => 'open', 'answers' => null, 'outside' => null, 'told' => 0, 'told_at' => now(), 'log' => [...($proof->log ?? []), ['what' => 'too_late', 'at' => now()->toDateTimeString()]]]);
        }
        Papers::sweep();
    }
}

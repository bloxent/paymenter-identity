<?php

namespace Paymenter\Extensions\Others\BloxentIdentity;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Events\Auth\Login;
use App\Events\Order\Creating as OrderCreating;
use App\Helpers\ExtensionHelper;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentIdentity\Livewire\Mine;
use Paymenter\Extensions\Others\BloxentIdentity\Livewire\Phone;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Door;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Link;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Proof;
use Throwable;

#[ExtensionMeta(
    name: 'Identity',
    description: 'Know who orders: papers, age and company, looked at by you or by Stripe, and deleted afterwards. And sign in with the account of a company.',
    version: '1.0.0',
    author: 'Bloxent by zrzur.com',
    url: 'https://github.com/bloxent/paymenter-identity',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cmVjdCB4PSIxMCIgeT0iMjYiIHdpZHRoPSIxMDgiIGhlaWdodD0iNzYiIHJ4PSIxMiIgZmlsbD0iIzU3NTE5OSIvPjxwYXRoIGQ9Ik0xMCAzOGExMiAxMiAwIDAgMSAxMi0xMmg4NGExMiAxMiAwIDAgMSAxMiAxMnY2SDEwWiIgZmlsbD0iIzhFODdFMCIvPjxwYXRoIGQ9Ik00MiA1M2M3IDAgMTEgNSAxMSAxMnMtNCAxMi0xMSAxMi0xMS01LTExLTEyIDQtMTIgMTEtMTJaIiBmaWxsPSIjRjJBQjYyIi8+PHBhdGggZD0iTTIzIDk0YzAtOSA4LTEzIDE5LTEzczE5IDQgMTkgMTNaIiBmaWxsPSIjRjJBQjYyIi8+PHJlY3QgeD0iNzIiIHk9IjU4IiB3aWR0aD0iMzQiIGhlaWdodD0iOCIgcng9IjQiIGZpbGw9IiNFREVCRkEiLz48cmVjdCB4PSI3MiIgeT0iNzQiIHdpZHRoPSIyNCIgaGVpZ2h0PSI4IiByeD0iNCIgZmlsbD0iIzhFODdFMCIvPjwvc3ZnPg=='
)]
class BloxentIdentity extends Extension
{
    private const string PATH = 'extensions/Others/BloxentIdentity/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'page', 'type' => 'placeholder', 'label' => new HtmlString('What is asked for, and who may sign in with a company, you set up under <a href="'.e(url('/admin/bloxent-identity')).'" style="text-decoration: underline">Identity</a>.')],
            ['name' => 'most', 'label' => 'Days papers may wait for you', 'type' => 'number', 'suffix' => 'days', 'default' => 30, 'min_value' => 3, 'max_value' => 90, 'required' => true, 'description' => 'They are deleted then, also when nobody has looked, and the customer is asked again.'],
            ['name' => 'stripe', 'label' => 'Key of Stripe', 'type' => 'password', 'required' => false, 'encrypted' => true, 'description' => 'Only when Stripe Identity shall look at documents. A restricted key that may write "Identity" is enough, and may read what was checked. Stripe takes money for each check.'],
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxidentity', __DIR__.'/resources/views');
        Lang::addNamespace('bxidentity', __DIR__.'/lang');
        Livewire::component('bxidentity.mine', Mine::class);
        Livewire::component('bxidentity.phone', Phone::class);
        Checks::$most = min(90, max(3, (int) ($this->config('most') ?: 30)));
        Stripe::$key = trim((string) $this->config('stripe'));

        Event::listen('permissions', fn (): array => ['admin.bxidentity.view' => 'See who was checked, and what is asked for', 'admin.bxidentity.decide' => 'Look at papers and decide', 'admin.bxidentity.update' => 'Change what is asked for', 'admin.bxidentity.doors' => 'Set up signing in with a company']);

        Route::middleware(['web', 'throttle:30,1'])->group(function (): void {
            Route::get('/signin/{slug}', [Entry::class, 'start'])->name('bxidentity.start')->where('slug', '[a-z0-9-]{1,40}');
            Route::get('/signin/{slug}/back', [Entry::class, 'back'])->name('bxidentity.back')->where('slug', '[a-z0-9-]{1,40}');
            Route::get('/identity/phone/{token}', Phone::class)->name('bxidentity.phone')->where('token', '[A-Za-z0-9]{48}');
            Route::post('/identity/phone/{token}', [Entry::class, 'handPhone'])->name('bxidentity.hand.phone')->where('token', '[A-Za-z0-9]{48}');
        });
        Route::middleware(['web', 'auth'])->group(function (): void {
            Route::get('/account/identity', Mine::class)->name('bxidentity.mine');
            Route::post('/account/identity/{proof}', [Entry::class, 'hand'])->name('bxidentity.hand')->whereNumber('proof')->middleware('throttle:20,1');
            Route::post('/account/signin/{slug}', [Entry::class, 'start'])->name('bxidentity.join')->where('slug', '[a-z0-9-]{1,40}')->middleware('throttle:20,1');
            Route::post('/account/signin/{slug}/leave', [Entry::class, 'leave'])->name('bxidentity.leave')->where('slug', '[a-z0-9-]{1,40}');
            Route::get('/admin/bloxent-identity/paper/{file}', [Entry::class, 'file'])->name('bxidentity.file')->whereNumber('file');
        });

        Event::listen('navigation.account', fn (): ?array => self::shows() ? ['name' => __('bxidentity::t.menu'), 'url' => route('bxidentity.mine'), 'icon' => 'ri-id-card', 'params' => [], 'priority' => 27] : null);
        Event::listen('auth.login', fn (): ?array => ($doors = Door::where('on', true)->orderBy('name')->get(['slug', 'name']))->isNotEmpty() ? ['view' => view('bxidentity::doors', ['doors' => $doors])] : null);
        Event::listen('pages.dashboard', fn (): ?array => Auth::check() && ($open = self::open(Auth::user()))->isNotEmpty() ? ['view' => view('bxidentity::ask', ['open' => $open, 'move' => false])] : null);
        Event::listen('body', function (): ?array {
            if (! request()->routeIs('cart') || ! Auth::check() || Auth::user()->role_id) {
                return null;
            }
            try {
                $needed = Checks::forCart(Auth::user());
            } catch (Throwable $e) {
                report($e);

                return null;
            }

            return $needed->isNotEmpty() ? ['view' => view('bxidentity::ask', ['open' => $needed->pluck('name'), 'move' => true])] : null;
        });

        Event::listen(OrderCreating::class, fn (OrderCreating $event) => Checks::orders($event->order));
        Event::listen(Login::class, fn (Login $event) => People::came($event->user));
        Hold::stand();

        // What the shop knows about a person goes along with Guard, and goes away with it.
        Event::listen('bxguard.data', fn (User $user): array => ['identity' => [
            'checks' => Proof::with('check')->where('user_id', $user->id)->get()->map(fn (Proof $one): array => ['check' => $one->check->name, 'state' => $one->state, 'until' => $one->until?->toDateString(), 'kept' => $one->kept, 'sent' => $one->answers, 'papers_waiting' => $one->files()->count()])->all(),
            'companies' => Link::with('door')->where('user_id', $user->id)->get()->map(fn (Link $one): array => ['name' => $one->door->name, 'email' => $one->email, 'last' => $one->last_at?->toDateTimeString()])->all(),
        ]]);
        Event::listen('bxguard.forget', function (User $user): void {
            Proof::where('user_id', $user->id)->get()->each(fn (Proof $one) => tap($one, Papers::drop(...))->delete());
            Link::where('user_id', $user->id)->delete();
        });

        if (app()->runningInConsole()) {
            Schedule::call(fn () => Checks::daily())->name('bxidentity-daily')->dailyAt('09:10')->withoutOverlapping(60)->onOneServer();
            Schedule::call(fn () => Proof::with('check', 'user')->whereNotNull('outside')->whereIn('state', ['open', 'again', 'waiting'])->where('updated_at', '>', now()->subDays(3))->lazyById(50)->each(fn (Proof $one) => Stripe::look($one)))->name('bxidentity-stripe')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
            Artisan::command('bxidentity:open', function (): int {
                $many = Door::where('only', true)->update(['only' => false]);
                $this->info($many ? 'Everybody can sign in with a password again.' : 'Nobody was kept from signing in with a password.');

                return 0;
            })->purpose('Lets everybody sign in with a password again, when the company sign-in does not work');
        }
    }

    /** Names of the checks this person can do something about. */
    private static function open(User $user)
    {
        return Proof::with('check')->where('user_id', $user->id)->get()->filter(fn (Proof $one): bool => $one->check->on && $one->isOpen())->map(fn (Proof $one): string => $one->check->name)->values();
    }

    private static function shows(): bool
    {
        return Auth::check() && (Proof::where('user_id', Auth::id())->exists() || Door::where('on', true)->exists());
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        foreach (glob(Papers::folder().'/*') ?: [] as $path) {
            unlink($path);
        }
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}

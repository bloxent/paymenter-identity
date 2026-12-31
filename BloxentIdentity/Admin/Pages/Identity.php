<?php

namespace Paymenter\Extensions\Others\BloxentIdentity\Admin\Pages;

use App\Models\Product;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\Width;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\BloxentIdentity\Checks;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Check;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Door;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Proof;
use Paymenter\Extensions\Others\BloxentIdentity\Oidc;
use Paymenter\Extensions\Others\BloxentIdentity\Papers;
use Paymenter\Extensions\Others\BloxentIdentity\Refused;
use Paymenter\Extensions\Others\BloxentIdentity\Stripe;

/** Who has to show what, what waits for a decision, and which companies sign in here. */
class Identity extends Page
{
    public const array TABS = ['waiting' => 'To decide', 'paid' => 'Paid, not started', 'people' => 'People', 'checks' => 'What is asked for', 'doors' => 'Company sign-in'];

    /** Ready checks, so nobody starts with an empty page. */
    public const array READY = [
        'id' => ['An identity document', [['front', 'Front of your document'], ['back', 'Back of your document'], ['selfie', 'A picture of you']], null],
        'age' => ['Proof of age', [['born', 'Your day of birth'], ['front', 'Front of your document']], 18],
        'place' => ['Proof of address', [['place', 'A bill or letter with your address']], null],
        'firm' => ['Company', [['text', 'Name of the company'], ['text', 'Number in the register'], ['paper', 'Extract from the register']], null],
    ];

    public const array MAKERS = [
        'entra' => ['Microsoft Entra', 'https://login.microsoftonline.com/<tenant>/v2.0', true], 'google' => ['Google', 'https://accounts.google.com', false], 'keycloak' => ['Keycloak', 'https://<host>/realms/<realm>', false],
        'authentik' => ['authentik', 'https://<host>/application/o/<application>/', false], 'okta' => ['Okta', 'https://<name>.okta.com', false], 'auth0' => ['Auth0', 'https://<name>.eu.auth0.com/', false], 'zitadel' => ['Zitadel', 'https://<name>.zitadel.cloud', false], 'other' => ['Something else', 'https://', false],
    ];

    protected string $view = 'bxidentity::admin';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-id-card-line';

    protected static ?string $title = 'Identity';

    protected static ?string $slug = 'bloxent-identity';

    #[Url]
    public string $tab = 'waiting';

    #[Url]
    public ?int $one = null;

    #[Url]
    public string $search = '';

    #[Url]
    public string $state = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxidentity.view');
    }

    public static function getNavigationBadge(): ?string
    {
        return ($many = Proof::where('state', 'waiting')->whereNull('outside')->count()) ? (string) $many : null;
    }

    private static function may(string $what): bool
    {
        return (bool) auth()->user()?->hasPermission("admin.bxidentity.$what");
    }

    /** Does something, and says what was in the way. */
    private function run(string $done, Closure $do): void
    {
        try {
            $do();
            Notification::make()->title($done)->success()->send();
        } catch (Refused $e) {
            Notification::make()->title(Str::headline($e->getMessage()) === $e->getMessage() || str_contains($e->getMessage(), ' ') ? $e->getMessage() : __('bxidentity::t.'.$e->getMessage()))->danger()->send();
            throw new Halt;
        }
    }

    public function acceptAction(): Action
    {
        return Action::make('accept')->label('Accept')->color('primary')->authorize(fn (): bool => self::may('decide'))->requiresConfirmation()->modalHeading('Accept')->modalDescription('The papers are deleted, and the customer hears that everything is fine.')
            ->action(fn (array $arguments) => $this->decide($arguments, 'accepted'));
    }

    public function againAction(): Action
    {
        return Action::make('again')->label('Ask once more')->color('gray')->authorize(fn (): bool => self::may('decide'))->modalHeading('What is missing?')->modalDescription('The customer reads this. The papers are deleted.')
            ->schema([Select::make('ready')->label('Often')->options(array_combine($all = ['The picture is not sharp. Please take it in good light.', 'A corner of the document is missing in the picture.', 'The document is no longer valid.', 'The name is another one than in your account.', 'The letter is older than three months.'], $all))->native(false)->live()->afterStateUpdated(fn (?string $state, callable $set) => $state && $set('text', $state)), Textarea::make('text')->label('Your words')->required()->maxLength(1000)->rows(3)])
            ->action(fn (array $arguments, array $data) => $this->decide($arguments, 'again', $data['text']));
    }

    public function refuseAction(): Action
    {
        return Action::make('refuse')->label('Do not accept')->color('danger')->authorize(fn (): bool => self::may('decide'))->modalHeading('Do not accept')->modalDescription('This person cannot send anything for it again until you ask them anew. The papers are deleted.')
            ->schema([Textarea::make('text')->label('A word for the customer')->maxLength(1000)->rows(3)])
            ->action(fn (array $arguments, array $data) => $this->decide($arguments, 'refused', $data['text'] ?? null));
    }

    private function decide(array $arguments, string $how, ?string $text = null): void
    {
        abort_unless(self::may('decide'), 403);
        $proof = Proof::with('check', 'user')->findOrFail((int) ($arguments['id'] ?? 0));
        $this->run('Decided. The papers are deleted.', fn () => Checks::decide($proof, $how, auth()->user(), $text));
        $this->one = Proof::where('state', 'waiting')->whereNull('outside')->orderBy('sent_at')->value('id');
    }

    /** Asks one person by hand. */
    public function askAction(): Action
    {
        return Action::make('ask')->label('Ask somebody')->authorize(fn (): bool => self::may('decide'))->modalHeading('Ask somebody')
            ->schema([
                Select::make('user')->label('Customer')->required()->searchable()->getSearchResultsUsing(fn (string $search): array => User::where(fn ($all) => $all->where('email', 'like', "%$search%")->orWhere('first_name', 'like', "%$search%")->orWhere('last_name', 'like', "%$search%"))->limit(20)->get()->mapWithKeys(fn (User $one): array => [$one->id => "$one->name, $one->email"])->all())->getOptionLabelUsing(fn ($value): ?string => User::find($value)?->email),
                Select::make('check')->label('For')->required()->options(fn (): array => Check::where('on', true)->pluck('name', 'id')->all())->native(false),
            ])
            ->action(function (array $data): void {
                abort_unless(self::may('decide'), 403);
                $this->run('They have a letter now', function () use ($data): void {
                    Checks::want(User::findOrFail($data['user']), Check::findOrFail($data['check']), true, true);
                });
            });
    }

    public function startAction(): Action
    {
        return Action::make('start')->label('Start it anyway')->color('gray')->size('sm')->authorize(fn (): bool => self::may('decide'))->requiresConfirmation()->modalDescription('The server is made now, although something is still missing.')
            ->action(function (array $arguments): void {
                abort_unless(self::may('decide'), 403);
                $this->run('It starts now', fn () => Checks::start(Service::findOrFail((int) ($arguments['id'] ?? 0))) ?: throw new Refused('This one does not wait any more.'));
            });
    }

    public function checkAction(): Action
    {
        return Action::make('check')->label('Change')->size('sm')->color('gray')->modalWidth(Width::ThreeExtraLarge)->authorize(fn (): bool => self::may('update'))
            ->modalHeading(fn (array $arguments): string => isset($arguments['id']) ? 'Change what is asked for' : 'Ask for something')
            ->fillForm(function (array $arguments): array {
                if (isset($arguments['id'])) {
                    return Check::findOrFail($arguments['id'])->only(['name', 'text', 'way', 'asks', 'age', 'moment', 'who', 'products', 'countries', 'sum', 'fresh', 'days', 'on']);
                }
                [$name, $asks, $age] = self::READY[$arguments['ready'] ?? 'id'] ?? self::READY['id'];

                return ['name' => $name, 'way' => 'own', 'asks' => array_map(fn (array $one): array => ['kind' => $one[0], 'label' => $one[1], 'needed' => true, 'keep' => false], $asks), 'age' => $age, 'moment' => 'order', 'who' => 'all', 'fresh' => true, 'on' => true];
            })
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('name')->label('Name')->required()->maxLength(80)->helperText('Customers read it.'),
                    Select::make('way')->label('Who looks at it')->options(['own' => 'You and your team'] + (Stripe::works() ? ['stripe' => 'Stripe Identity'] : []))->required()->native(false)->live()->helperText(Stripe::works() ? null : 'For Stripe, put its key into the settings of the extension.'),
                ]),
                Textarea::make('text')->label('A word before it')->maxLength(2000)->rows(2)->helperText('Why you ask, for example. Customers read it.'),
                Repeater::make('asks')->label('What they send')->visible(fn (callable $get): bool => $get('way') !== 'stripe')->minItems(1)->maxItems(10)->reorderable()->columns(2)->addActionLabel('One more')->schema([
                    Select::make('kind')->label('Kind')->options(Check::FILES + Check::WORDS)->required()->native(false)->live(),
                    TextInput::make('label')->label('What customers read')->required()->maxLength(190),
                    Toggle::make('needed')->label('Has to be there')->default(true),
                    Toggle::make('keep')->label('Keep the answer afterwards')->visible(fn (callable $get): bool => isset(Check::WORDS[$get('kind')]))->helperText('Pictures and files are never kept.'),
                ]),
                TextInput::make('age')->label('Least age')->numeric()->integer()->minValue(12)->maxValue(99)->suffix('years')->helperText('Counts with a day of birth, or with Stripe. Only "18 or older" is kept, not the day.'),
                Grid::make(2)->schema([
                    Select::make('moment')->label('When')->options(['order' => 'Before they can order', 'start' => 'After paying, before the server starts'])->required()->native(false),
                    Select::make('who')->label('Who')->options(['all' => 'Everybody', 'products' => 'Who orders some products', 'hand' => 'Only whom I ask'])->required()->native(false)->live(),
                ]),
                Select::make('products')->label('These products')->multiple()->searchable()->visible(fn (callable $get): bool => $get('who') === 'products')->required(fn (callable $get): bool => $get('who') === 'products')->options(fn (): array => Product::orderBy('name')->pluck('name', 'id')->all()),
                Grid::make(2)->visible(fn (callable $get): bool => $get('who') !== 'hand')->schema([
                    TextInput::make('sum')->label('Only from this sum on')->numeric()->minValue(0)->maxValue(9999999)->helperText('The same number for every currency.'),
                    Select::make('countries')->label('Only from these countries')->multiple()->searchable()->options((array) config('app.countries'))->helperText('Somebody without a country in the account is asked, too.'),
                ]),
                Toggle::make('fresh')->label('Only people without a running service')->visible(fn (callable $get): bool => $get('who') !== 'hand'),
                TextInput::make('days')->label('Ask again after')->numeric()->integer()->minValue(1)->maxValue(3650)->suffix('days')->helperText('Empty: once is enough.'),
                Toggle::make('on')->label('Turned on')->default(true),
            ])
            ->action(function (array $data, array $arguments): void {
                abort_unless(self::may('update'), 403);
                $data['asks'] = $data['way'] === 'stripe' ? [] : array_values(array_map(fn (array $one): array => ['kind' => $one['kind'], 'label' => $one['label'], 'needed' => (bool) ($one['needed'] ?? true), 'keep' => (bool) ($one['keep'] ?? false)], $data['asks'] ?? []));
                $data = array_merge(['text' => null, 'age' => null, 'sum' => null, 'countries' => null, 'products' => null, 'days' => null, 'fresh' => false], $data);
                $data['products'] = array_map(intval(...), $data['products'] ?? []);
                $one = isset($arguments['id']) ? Check::findOrFail($arguments['id']) : new Check;
                $this->run('Saved', function () use ($one, $data): void {
                    // What somebody has sent is read with the questions it was sent for.
                    if ($one->exists && $one->asks !== $data['asks'] && $one->proofs()->where('state', 'waiting')->exists()) {
                        throw new Refused('Somebody has sent something for this. Decide that first, then change what is sent.');
                    }
                    $one->fill($data)->save();
                });
                if (! $one->on || $one->wasChanged(['who', 'moment', 'products', 'sum', 'countries', 'fresh'])) {
                    $this->let();
                }
            });
    }

    /** After a change of the rules some servers have nothing to wait for any more. */
    private function let(): void
    {
        User::whereIn('id', DB::table('ext_bxidentity_waits')->join('services', 'services.id', '=', 'service_id')->where('passed', false)->select('user_id'))->lazyById(50)->each(fn (User $one) => Checks::release($one));
    }

    public function dropCheckAction(): Action
    {
        return Action::make('dropCheck')->label('Delete')->size('sm')->color('danger')->link()->authorize(fn (): bool => self::may('update'))->requiresConfirmation()->modalDescription('Everything that was sent and decided for it goes, too. To pause it, turn it off instead.')
            ->action(function (array $arguments): void {
                abort_unless(self::may('update'), 403);
                $check = Check::findOrFail((int) ($arguments['id'] ?? 0));
                $check->proofs()->lazyById(100)->each(fn (Proof $one) => Papers::drop($one));
                $check->delete();
                $this->let();
                Notification::make()->title('Deleted')->success()->send();
            });
    }

    public function doorAction(): Action
    {
        return Action::make('door')->label(fn (array $arguments): string => isset($arguments['id']) ? 'Change' : 'Add one')->size('sm')->color(fn (array $arguments): string => isset($arguments['id']) ? 'gray' : 'primary')->modalWidth(Width::ThreeExtraLarge)->authorize(fn (): bool => self::may('doors'))
            ->modalHeading(fn (array $arguments): string => isset($arguments['id']) ? 'Change the company sign-in' : 'Add a company sign-in')
            ->fillForm(fn (array $arguments): array => isset($arguments['id']) ? Door::findOrFail($arguments['id'])->only(['name', 'issuer', 'client', 'scopes', 'domains', 'trust', 'makes', 'only', 'second', 'claim', 'roles', 'on']) : ['scopes' => 'openid email profile', 'makes' => true, 'on' => true, 'domains' => [], 'roles' => []])
            ->schema(fn (array $arguments): array => [
                Select::make('maker')->label('Where are the accounts?')->visible(! isset($arguments['id']))->options(array_map(fn (array $one): string => $one[0], self::MAKERS))->native(false)->live()->dehydrated(false)->afterStateUpdated(function (?string $state, callable $set): void {
                    if ($is = self::MAKERS[$state] ?? null) {
                        $set('name', $state === 'other' ? '' : $is[0]);
                        $set('issuer', $is[1]);
                        $set('trust', $is[2]);
                    }
                }),
                Grid::make(2)->schema([
                    TextInput::make('name')->label('Name')->required()->maxLength(60)->helperText('It stands on the button: Sign in with …'),
                    TextInput::make('issuer')->label('Address (issuer)')->required()->maxLength(255)->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        Oidc::fits((string) $value) && ! str_contains((string) $value, '<') || $fail('A complete https address, without anything in < >.');
                    }),
                    TextInput::make('client')->label('Client ID')->required()->maxLength(255),
                    TextInput::make('secret')->label('Client secret')->password()->maxLength(1000)->autocomplete('new-password')->helperText(isset($arguments['id']) ? 'Leave it empty to keep the one that is there.' : 'Empty for a public client.'),
                ]),
                TagsInput::make('domains')->label('Mail domains of the company')->placeholder('example.com')->helperText('With one here, nobody else comes in this way. For your own team it has to be here.')->nestedRecursiveRules(['regex:/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i']),
                Grid::make(2)->schema([
                    Toggle::make('makes')->label('Make an account for new people'),
                    Toggle::make('trust')->label('Its addresses are right')->helperText('For providers that do not say so themselves, like Entra. Only when nobody there can choose an address of somebody else.'),
                    Toggle::make('only')->label('No password for these domains')->helperText('People of these domains can only come in this way. If it breaks: php artisan bxidentity:open')->rule(fn (callable $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        $value && ! $get('domains') && $fail('Name the domains first.');
                    }),
                    Toggle::make('second')->label('It asks for a second step itself')->helperText('Then the shop does not ask for its own.'),
                ]),
                TextInput::make('scopes')->label('Scopes')->required()->maxLength(255)->rule('regex:/^openid( [\w.:\/-]+)*$/')->helperText('Starts with openid.'),
                TextInput::make('claim')->label('Where the groups stand')->maxLength(80)->placeholder('groups')->visible(fn (): bool => self::boss())->rule('regex:/^[\w.:\/-]+$/')->helperText('For Keycloak often realm_access.roles.'),
                Repeater::make('roles')->label('Groups and roles')->visible(fn (): bool => self::boss())->columns(2)->defaultItems(0)->maxItems(20)->addActionLabel('Add a group')->schema([
                    TextInput::make('group')->label('Group there')->required()->maxLength(190),
                    Select::make('role')->label('Role here')->required()->options(fn (): array => Role::orderBy('name')->pluck('name', 'id')->all())->native(false),
                ])->helperText('The first one that fits counts. Who leaves the group loses the role with the next sign-in. Roles given by hand stay.'),
                Toggle::make('on')->label('Turned on'),
            ])
            ->action(function (array $data, array $arguments): void {
                abort_unless(self::may('doors'), 403);
                $door = isset($arguments['id']) ? Door::findOrFail($arguments['id']) : new Door;
                if (! self::boss()) {
                    // Who may not do everything cannot give out roles this way.
                    unset($data['roles'], $data['claim']);
                }
                $data['domains'] = array_values(array_unique(array_map(mb_strtolower(...), $data['domains'] ?? [])));
                $data['issuer'] = trim($data['issuer']);
                if (($data['secret'] ?? '') === '' || $data['secret'] === null) {
                    unset($data['secret']);
                }
                $door->exists || $data['slug'] = self::slug($data['name']);
                $door->fill($data)->save();
                Notification::make()->title('Saved. Press "Try it" now.')->success()->send();
            });
    }

    /** Only somebody who may do everything can say who may do what. */
    private static function boss(): bool
    {
        return in_array('*', auth()->user()?->role?->permissions ?? [], true);
    }

    private static function slug(string $name): string
    {
        $slug = substr(Str::slug($name) ?: 'company', 0, 30);
        while (Door::where('slug', $try = $slug.($n ?? ''))->exists()) {
            $n = ($n ?? 1) + 1;
        }

        return $try;
    }

    public function tryAction(): Action
    {
        return Action::make('try')->label('Try it')->size('sm')->color('gray')->authorize(fn (): bool => self::may('doors'))->action(function (array $arguments): void {
            $door = Door::findOrFail((int) ($arguments['id'] ?? 0));
            $this->run('It answers. Now sign in with it yourself, in another browser.', fn () => (new Oidc($door))->about(true));
        });
    }

    public function dropDoorAction(): Action
    {
        return Action::make('dropDoor')->label('Delete')->size('sm')->color('danger')->link()->authorize(fn (): bool => self::may('doors'))->requiresConfirmation()->modalDescription('The accounts here stay. Whoever has never had a password gets one with "Forgot password".')
            ->action(function (array $arguments): void {
                abort_unless(self::may('doors'), 403);
                Door::findOrFail((int) ($arguments['id'] ?? 0))->delete();
                Notification::make()->title('Deleted')->success()->send();
            });
    }

    public function show(int $id): void
    {
        $this->one = $id;
    }

    protected function getViewData(): array
    {
        abort_unless(self::canAccess(), 403);
        $tab = isset(self::TABS[$this->tab]) ? $this->tab : 'waiting';
        $may = ['decide' => self::may('decide'), 'update' => self::may('update'), 'doors' => self::may('doors')];

        return ['on' => $tab, 'may' => $may, 'many' => ['waiting' => Proof::where('state', 'waiting')->count(), 'paid' => $paid = DB::table('ext_bxidentity_waits')->where('passed', false)->count()]] + match ($tab) {
            'waiting' => ['rows' => $rows = Proof::with('user', 'check')->where('state', 'waiting')->orderBy('sent_at')->limit(100)->get(), 'proof' => $proof = $may['decide'] ? ($rows->firstWhere('id', $this->one) ?? $rows->first()) : null, 'facts' => $proof ? $this->facts($proof) : []],
            'paid' => ['rows' => $paid ? Service::with('user', 'product')->whereIn('id', DB::table('ext_bxidentity_waits')->where('passed', false)->select('service_id'))->orderBy('id')->limit(100)->get() : collect(), 'since' => DB::table('ext_bxidentity_waits')->where('passed', false)->pluck('at', 'service_id')],
            'people' => ['rows' => Proof::with('user', 'check')->when(isset(Proof::STATES[$this->state]), fn ($all) => $all->where('state', $this->state))->when(trim($this->search) !== '', fn ($all) => $all->whereHas('user', fn ($who) => $who->where('email', 'like', '%'.trim($this->search).'%')->orWhere('first_name', 'like', '%'.trim($this->search).'%')->orWhere('last_name', 'like', '%'.trim($this->search).'%')))->orderByDesc('updated_at')->limit(100)->get()],
            'checks' => ['rows' => Check::withCount(['proofs as good' => fn ($all) => $all->where('state', 'accepted'), 'proofs as open' => fn ($all) => $all->whereIn('state', ['open', 'again', 'waiting'])])->orderBy('id')->get()],
            default => ['rows' => Door::withCount('links')->orderBy('name')->get()],
        };
    }

    /** What the account says, beside what was sent. @return array<string, string> */
    private function facts(Proof $proof): array
    {
        $user = $proof->user;
        $has = $user->properties()->pluck('value', 'key');

        return array_filter(['Name' => $user->name, 'E-mail' => $user->email, 'Address' => trim(collect(['address', 'address2', 'zip', 'city'])->map(fn (string $key): string => (string) ($has[$key] ?? ''))->filter()->join(', ')), 'Country' => ($has['country'] ?? '') === '' ? '' : (string) (config('app.countries')[$has['country']] ?? $has['country']), 'Company' => (string) ($has['company_name'] ?? ''), 'Customer since' => $user->created_at?->format('j M Y') ?? '', 'Services' => (string) $user->services()->where('status', 'active')->count()], fn (string $one): bool => $one !== '');
    }
}

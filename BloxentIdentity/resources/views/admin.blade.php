@php
    use Paymenter\Extensions\Others\BloxentIdentity\Admin\Pages\Identity; use Paymenter\Extensions\Others\BloxentIdentity\Models\Check; use Paymenter\Extensions\Others\BloxentIdentity\Models\Proof;
    $tone = ['accepted' => 'is-on', 'refused' => 'is-bad', 'again' => 'is-wait', 'waiting' => 'is-wait', 'open' => 'is-off'];
    $person = fn ($user): string => \App\Admin\Resources\UserResource::getUrl('edit', ['record' => $user]);
@endphp
<x-filament-panels::page>
@include('bxidentity::look')
<div class="bxy">
    <div class="bxy-set" role="tablist">@foreach (Identity::TABS as $key => $name)<button type="button" role="tab" class="bxy-key" aria-selected="{{ $on === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')">{{ $name }}{{ ($many[$key] ?? 0) ? ' ('.$many[$key].')' : '' }}</button>@endforeach</div>

    @if ($on === 'waiting')
        @if ($rows->isEmpty())
        <section class="bxy-box"><h2>Nothing waits for you</h2><p class="bxy-soft">When somebody sends their papers, you get a letter and find them here. What is asked for, and from whom, you choose under "What is asked for".</p>@if ($may['decide'])<div>{{ $this->askAction }}</div>@endif</section>
        @else
        <div class="bxy-case">
            <section class="bxy-box"><div class="bxy-pick">@foreach ($rows as $one)<button type="button" wire:key="pick-{{ $one->id }}" wire:click="show({{ $one->id }})" aria-current="{{ $proof?->id === $one->id ? 'true' : 'false' }}"><b>{{ $one->user->name }}</b><br><span class="bxy-soft">{{ $one->check->name }}, {{ $one->sent_at?->diffForHumans() }}</span></button>@endforeach</div>@if ($may['decide'])<div>{{ $this->askAction }}</div>@endif</section>
            @if ($proof)
            <section class="bxy-box" wire:key="case-{{ $proof->id }}">
                <div class="bxy-row"><h2>{{ $proof->check->name }}</h2>@if ($proof->outside)<span class="bxy-state is-wait">Stripe is looking at it</span>@endif</div>
                <div class="bxy-two">
                    <div style="display: grid; gap: .5rem"><p class="bxy-soft">In the account</p><dl class="bxy-facts">@foreach ($facts as $key => $value)<dt>{{ $key }}</dt><dd>@if ($key === 'Name')<a href="{{ $person($proof->user) }}" style="text-decoration: underline">{{ $value }}</a>@else{{ $value }}@endif</dd>@endforeach</dl></div>
                    @if ($proof->answers)<div style="display: grid; gap: .5rem"><p class="bxy-soft">What they wrote</p><dl class="bxy-facts">@foreach ($proof->check->asks as $at => $ask)@isset($proof->answers[$at])<dt>{{ $ask['label'] }}</dt><dd style="white-space: pre-line">{{ $proof->answers[$at] }}@if ($ask['kind'] === 'born') ({{ \Paymenter\Extensions\Others\BloxentIdentity\Checks::age($proof->answers[$at]) }} years)@endif</dd>@endisset @endforeach</dl></div>@endif
                </div>
                @if ($proof->files->isNotEmpty())
                <div class="bxy-papers">@foreach ($proof->files as $file)<figure style="display: grid; gap: .4rem"><figcaption class="bxy-soft">{{ $proof->check->asks[$file->ask]['label'] ?? 'File' }}</figcaption>
                    <a class="bxy-paper" href="{{ route('bxidentity.file', $file->id) }}" target="_blank" rel="noopener">@if ($file->mime === 'application/pdf')<span style="display: grid; place-items: center; height: 16rem; font-weight: 600">Open the PDF ({{ max(1, intdiv($file->size, 1024)) }} KB)</span>@else<img src="{{ route('bxidentity.file', $file->id) }}" alt="{{ $proof->check->asks[$file->ask]['label'] ?? 'File' }}" loading="lazy"><i aria-hidden="true">Only for this check<br>{{ auth()->user()->name }}, {{ now()->format('j M Y') }}</i>@endif</a></figure>@endforeach</div>
                @endif
                <div class="bxy-set" style="gap: .5rem">{{ ($this->acceptAction)(['id' => $proof->id]) }}{{ ($this->againAction)(['id' => $proof->id]) }}{{ ($this->refuseAction)(['id' => $proof->id]) }}</div>
                <p class="bxy-soft">With each of these three, papers and answers are deleted. That you have looked at them is written down.</p>
            </section>
            @else<section class="bxy-box"><p class="bxy-soft">Your role may see who was checked, but not the papers.</p></section>@endif
        </div>
        @endif

    @elseif ($on === 'paid')
    <section class="bxy-box"><h2>Paid, but not started yet</h2>
        @if ($rows->isNotEmpty())<div class="bxy-wide"><table><thead><tr><th>Customer</th><th>Service</th><th>Waits since</th><th></th></tr></thead><tbody>@foreach ($rows as $one)<tr wire:key="paid-{{ $one->id }}"><td><a href="{{ $person($one->user) }}" style="text-decoration: underline">{{ $one->user->name }}</a><br><span class="bxy-soft">{{ $one->user->email }}</span></td><td>{{ $one->product->name }} (#{{ $one->id }})</td><td>{{ \Illuminate\Support\Carbon::parse($since[$one->id])->diffForHumans() }}</td><td class="is-sum">@if ($may['decide']){{ ($this->startAction)(['id' => $one->id]) }}@endif</td></tr>@endforeach</tbody></table></div>
        @else<p class="bxy-soft">No server waits for papers.</p>@endif
        <p class="bxy-soft">A server starts by itself as soon as everything is accepted. If you do not accept somebody, cancel the service and give the money back yourself.</p>
    </section>

    @elseif ($on === 'people')
    <section class="bxy-box">
        <div class="bxy-row"><div class="bxy-set">@foreach (['' => 'All'] + Proof::STATES as $key => $name)<button type="button" class="bxy-key" aria-selected="{{ $state === $key ? 'true' : 'false' }}" wire:click="$set('state', '{{ $key }}')">{{ $name }}</button>@endforeach</div>
        <div class="bxy-set"><x-filament::input.wrapper><x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Name or e-mail" aria-label="Name or e-mail" /></x-filament::input.wrapper>@if ($may['decide']){{ $this->askAction }}@endif</div></div>
        @if ($rows->isNotEmpty())<div class="bxy-wide"><table><thead><tr><th>Customer</th><th>For</th><th>State</th><th>Decided by</th><th>Kept</th><th></th></tr></thead><tbody>@foreach ($rows as $one)@php($last = collect($one->log)->whereIn('what', ['accepted', 'refused', 'again'])->last())<tr wire:key="person-{{ $one->id }}"><td><a href="{{ $person($one->user) }}" style="text-decoration: underline">{{ $one->user->name }}</a><br><span class="bxy-soft">{{ $one->user->email }}</span></td><td>{{ $one->check->name }}</td><td><span class="bxy-state {{ $tone[$one->state] }}">{{ $one->state === 'accepted' && ! $one->isGood() ? 'Too old' : Proof::STATES[$one->state] }}</span>@if ($one->until)<br><span class="bxy-soft">until {{ $one->until->format('j M Y') }}</span>@endif</td><td style="white-space: nowrap">{{ $last['by'] ?? '' }}<br><span class="bxy-soft">{{ isset($last) ? \Illuminate\Support\Carbon::parse($last['at'])->format('j M Y') : '' }}</span></td><td>@if ($may['decide'])@foreach ($one->kept ?? [] as $key => $value)<span class="bxy-soft">{{ $key }}:</span> {{ $value }}<br>@endforeach @endif</td><td class="is-sum">@if ($may['decide'] && in_array($one->state, ['open', 'again', 'refused'], true)){{ ($this->acceptAction)(['id' => $one->id])->label('Accept without papers')->link() }}@endif</td></tr>@endforeach</tbody></table></div>
        @else<p class="bxy-soft">Nobody here.</p>@endif
    </section>

    @elseif ($on === 'checks')
    @if ($may['update'])<section class="bxy-box"><h2>Ask for something new</h2><div class="bxy-set" style="gap: .5rem">@foreach (Identity::READY as $key => $ready){{ ($this->checkAction)(['ready' => $key])->label($ready[0]) }}@endforeach</div><p class="bxy-soft">Take what fits best, and change it as you like. Ask only for what you need: in many countries you have to have a reason for it.</p></section>@endif
    @if ($rows->isNotEmpty())<section class="bxy-box"><ul class="bxy-list">@foreach ($rows as $one)<li wire:key="check-{{ $one->id }}"><div style="align-items: center"><span><b>{{ $one->name }}</b><br>
        <span class="bxy-soft">{{ $one->who === 'hand' ? 'Only whom you ask' : ($one->moment === 'start' ? 'After paying, before the server starts' : 'Before ordering').', '.($one->who === 'products' ? 'for '.count($one->products ?? []).' products' : 'for everybody').($one->sum ? ', from '.number_format($one->sum, 2).' on' : '').($one->countries ? ', from '.count($one->countries).' countries' : '').($one->fresh ? ', without a running service' : '') }}. {{ $one->way === 'stripe' ? 'Stripe looks at it.' : collect($one->asks)->pluck('label')->join(', ').'.' }} {{ $one->good }} accepted, {{ $one->open }} open.</span><br>
        <span class="bxy-state {{ $one->on ? 'is-on' : 'is-off' }}">{{ $one->on ? 'On' : 'Off' }}</span></span>@if ($may['update'])<span class="bxy-set" style="gap: .75rem">{{ ($this->checkAction)(['id' => $one->id]) }}{{ ($this->dropCheckAction)(['id' => $one->id]) }}</span>@endif</div></li>@endforeach</ul></section>@endif

    @else
    <section class="bxy-box">
        <div class="bxy-row"><h2>Companies that sign in here</h2>@if ($may['doors']){{ $this->doorAction }}@endif</div>
        @if ($rows->isNotEmpty())<ul class="bxy-list">@foreach ($rows as $one)<li wire:key="door-{{ $one->id }}"><div style="align-items: center"><span style="min-width: 0"><b>{{ $one->name }}</b><br><span class="bxy-soft">{{ $one->issuer }}<br>{{ $one->links_count }} people{{ $one->domains ? ', '.implode(', ', $one->domains) : '' }}{{ $one->only ? ', without a password' : '' }}</span><br><span class="bxy-state {{ $one->on ? 'is-on' : 'is-off' }}">{{ $one->on ? 'On' : 'Off' }}</span></span>@if ($may['doors'])<span class="bxy-set" style="gap: .75rem">{{ ($this->tryAction)(['id' => $one->id]) }}{{ ($this->doorAction)(['id' => $one->id]) }}{{ ($this->dropDoorAction)(['id' => $one->id]) }}</span>@endif</div>
            <p class="bxy-soft" style="margin-top: .5rem">Redirect address for the provider: <code dir="ltr">{{ route('bxidentity.back', $one->slug) }}</code></p></li>@endforeach</ul>
        @else<p class="bxy-soft">With Microsoft Entra, Google, Keycloak, authentik, Okta, Auth0, Zitadel and everything else that speaks OpenID Connect. Add one, and give the provider the address you see here afterwards.</p>@endif
    </section>
    @endif
    <p class="bxy-by" dir="ltr">Bloxent Identity by <a href="https://zrzur.com" target="_blank" rel="noopener">zrzur.com</a></p>
</div>
</x-filament-panels::page>

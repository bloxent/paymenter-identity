<div class="bx bx-page" @if ($phone) wire:poll.4s @elseif ($waits) wire:poll.10s="look" @endif>
    @include('bxidentity::kit')
    <div class="bx-stack">
        <div class="bx-stack is-close"><h1 class="bx-title">{{ __('bxidentity::t.menu') }}</h1><p class="bx-quiet">{{ __('bxidentity::t.about') }}</p></div>
        @if (session('error')) <p role="alert" class="bx-state is-bad">{{ session('error') }}</p> @endif
        @if (session('success')) <p role="status" class="bx-state is-good">{{ session('success') }}</p> @endif
        @if ($proofs->isEmpty()) <p class="bx-state is-good">{{ __('bxidentity::t.nothing') }}</p> @endif
        @foreach ($proofs as $proof)
            <section class="bx-box bx-stack" wire:key="proof-{{ $proof->id }}-{{ $proof->state }}">
                <div class="bx-row is-apart"><h2 class="bx-head">{{ $proof->check->name }}</h2>
                    <span class="bx-state {{ ['accepted' => 'is-good', 'refused' => 'is-bad', 'again' => 'is-bad', 'waiting' => 'is-wait'][$proof->state] ?? '' }}">{{ __("bxidentity::t.is_$proof->state") }}</span></div>
                @if ($proof->check->text && $proof->isOpen()) <p style="white-space: pre-line">{{ $proof->check->text }}</p> @endif
                @if ($proof->text && in_array($proof->state, ['again', 'refused'], true)) <p style="white-space: pre-line; font-weight: 600">{{ $proof->text }}</p> @endif
                @if ($proof->state === 'waiting') <p class="bx-quiet">{{ __('bxidentity::t.waiting_about') }}</p> @endif
                @if ($proof->state === 'accepted') <p class="bx-quiet">{{ $proof->until ? __('bxidentity::t.good_until', ['day' => $proof->until->isoFormat('LL')]) : __('bxidentity::t.good') }}</p> @endif
                @if ($proof->isOpen())
                    @if ($proof->check->way === 'stripe')
                        <p class="bx-quiet">{{ __('bxidentity::t.stripe_about') }}</p>
                        @error("proof$proof->id") <p role="alert" class="bx-state is-bad">{{ $message }}</p> @enderror
                        <div class="bx-fit"><x-button.primary type="button" wire:click="stripe({{ $proof->id }})" wire:loading.attr="disabled">{{ __('bxidentity::t.stripe_go') }}</x-button.primary></div>
                    @elseif ($phone === $proof->id)
                        <div class="bx-stack"><p>{{ __('bxidentity::t.phone_about') }}</p><div class="bxi-code" role="img" aria-label="{{ __('bxidentity::t.phone') }}">{!! $code !!}</div>
                            <div class="bx-row"><span class="bx-state is-wait">{{ __('bxidentity::t.phone_waits') }}</span><button type="button" class="bx-link" wire:click="noPhone">{{ __('bxidentity::t.here') }}</button></div></div>
                        <style>.bxi-code { background: #fff; padding: .5rem; border-radius: .6rem; width: fit-content; } .bxi-code svg { display: block; width: 13rem; height: 13rem; max-width: 100%; }</style>
                    @else
                        <div class="bx-fit"><button type="button" class="bx-link" wire:click="onPhone({{ $proof->id }})">{{ __('bxidentity::t.phone') }}</button></div>
                        <div wire:ignore>@include('bxidentity::form', ['to' => route('bxidentity.hand', $proof->id)])</div>
                    @endif
                @endif
            </section>
        @endforeach
        @if ($doors->isNotEmpty())
            <section class="bx-box bx-stack">
                <div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxidentity::t.companies') }}</h2><p class="bx-quiet">{{ __('bxidentity::t.companies_about') }}</p></div>
                <ul class="bx-list">
                    @foreach ($doors as $door)
                        @php $link = $links->get($door->id); @endphp
                        <li class="bx-row is-apart" wire:key="door-{{ $door->id }}">
                            <div class="bx-stack is-close"><p style="font-weight: 600">{{ $door->name }}</p>@if ($link) <p class="bx-quiet"><bdi dir="ltr">{{ $link->email }}</bdi></p> @endif</div>
                            @if (! $link || ! $link->role)
                            <form method="post" action="{{ route($link ? 'bxidentity.leave' : 'bxidentity.join', $door->slug) }}">@csrf<button type="submit" class="bx-link">{{ __($link ? 'bxidentity::t.leave' : 'bxidentity::t.join') }}</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>

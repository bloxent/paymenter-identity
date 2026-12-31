<div class="bx bx-page">
    @include('bxidentity::kit')
    <section class="bx-box bx-stack">
        <h1 class="bx-title">{{ $proof->check->name }}</h1>
        @if ($proof->isOpen())
            @if ($proof->check->text) <p style="white-space: pre-line">{{ $proof->check->text }}</p> @endif
            @include('bxidentity::form', ['to' => route('bxidentity.hand.phone', $token)])
        @else
            <p class="bx-state is-good">{{ __('bxidentity::t.phone_done') }}</p>
        @endif
    </section>
</div>

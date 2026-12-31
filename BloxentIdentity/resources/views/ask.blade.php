@include('bxidentity::kit')
<section class="bx bx-box bx-row is-apart" style="margin-bottom: 1rem" @if ($move) x-data x-init="(document.querySelector('main') ?? document.body).prepend($el)" @endif>
    <div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxidentity::t.ask') }}</h2><p class="bx-quiet">{{ $open->join(', ') }}</p></div>
    <div class="bx-fit"><a href="{{ route('bxidentity.mine') }}"><x-button.primary type="button" tabindex="-1">{{ __('bxidentity::t.show') }}</x-button.primary></a></div>
</section>

@include('bxidentity::kit')
<div class="bx bx-stack" style="--bx-gap: .6rem">
    @if (session('error')) <p role="alert" class="bx-state is-bad">{{ session('error') }}</p> @endif
    @foreach ($doors as $door)
        <a href="{{ route('bxidentity.start', $door->slug) }}" class="block"><x-button.secondary type="button" tabindex="-1" class="w-full">{{ __('bxidentity::t.door_with', ['name' => $door->name]) }}</x-button.secondary></a>
    @endforeach
</div>

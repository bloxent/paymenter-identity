@php use Paymenter\Extensions\Others\BloxentIdentity\Models\Check; $no = session('bxidentity-no'); @endphp
<form method="post" action="{{ $to }}" enctype="multipart/form-data" class="bx-stack" x-data="{
        busy: false, names: {},
        async take(event, at) {
            const box = event.target, file = box.files[0];
            this.names[at] = file?.name ?? '';
            if (! file?.type.startsWith('image/')) return;
            this.busy = true;
            try {
                const picture = await createImageBitmap(file, { imageOrientation: 'from-image' }), much = Math.min(1, 2200 / Math.max(picture.width, picture.height)), paper = document.createElement('canvas');
                paper.width = Math.round(picture.width * much); paper.height = Math.round(picture.height * much);
                paper.getContext('2d').drawImage(picture, 0, 0, paper.width, paper.height);
                const small = await new Promise((done) => paper.toBlob(done, 'image/jpeg', 0.88));
                if (small) { const all = new DataTransfer(); all.items.add(new File([small], 'picture.jpg', { type: 'image/jpeg' })); box.files = all.files; }
            } catch {} finally { this.busy = false; }
        },
    }" x-on:submit="busy = true">
    @csrf
    @if ($no && $no[0] === $proof->id) <p role="alert" class="bx-state is-bad">{{ $no[1] }}</p> @endif
    @foreach ($proof->check->asks as $at => $ask)
        @php $id = "ask-$proof->id-$at"; $needed = $ask['needed'] ?? true; $more = $needed ? '' : ' ('.__('bxidentity::t.optional').')'; @endphp
        @if (isset(Check::FILES[$ask['kind']]))
            <div class="bx-stack is-close">
                <label for="{{ $id }}" style="font-weight: 600">{{ $ask['label'] }}{{ $more }}</label>
                @if (in_array($ask['kind'], ['front', 'back', 'selfie', 'place'], true)) <p class="bx-quiet">{{ __('bxidentity::t.how_'.($ask['kind'] === 'back' ? 'front' : $ask['kind'])) }}</p> @endif
                <label for="{{ $id }}" class="bxi-file"><span x-text="names[{{ $at }}] || @js(__('bxidentity::t.pick'))">{{ __('bxidentity::t.pick') }}</span>
                    <input id="{{ $id }}" type="file" name="files[{{ $at }}]" accept="image/jpeg,image/png,image/webp{{ $ask['kind'] === 'selfie' ? '' : ',application/pdf' }}" @if ($ask['kind'] === 'selfie') capture="user" @endif @required($needed) x-on:change="take($event, {{ $at }})"></label>
            </div>
        @elseif ($ask['kind'] === 'yes')
            <label class="bx-row" style="flex-wrap: nowrap; align-items: start"><input type="checkbox" name="words[{{ $at }}]" value="1" @required($needed) style="margin-top: .25rem; flex-shrink: 0"><span>{{ $ask['label'] }}{{ $more }}</span></label>
        @elseif ($ask['kind'] === 'long')
            <div class="bx-stack is-close"><label for="{{ $id }}" style="font-weight: 600">{{ $ask['label'] }}{{ $more }}</label><x-form.textarea name="words[{{ $at }}]" :id="$id" :required="$needed" maxlength="2000" rows="4" /></div>
        @else
            <div class="bx-stack is-close"><label for="{{ $id }}" style="font-weight: 600">{{ $ask['label'] }}{{ $more }}</label><x-form.input name="words[{{ $at }}]" :id="$id" :type="$ask['kind'] === 'born' ? 'date' : 'text'" :required="$needed" maxlength="190" autocomplete="{{ $ask['kind'] === 'born' ? 'bday' : 'off' }}" /></div>
        @endif
    @endforeach
    <p class="bx-quiet">{{ __('bxidentity::t.kept') }}</p>
    <div class="bx-row"><div class="bx-fit"><x-button.primary type="submit" x-bind:disabled="busy">{{ __('bxidentity::t.send') }}</x-button.primary></div>{{ $slot ?? '' }}</div>
</form>
@once
<style>.bxi-file { position: relative; display: flex; align-items: center; min-height: 3.5rem; padding: .75rem 1rem; border: 1px dashed color-mix(in srgb, currentColor 35%, transparent); border-radius: .6rem; cursor: pointer; overflow-wrap: anywhere; transition: border-color .15s, background-color .15s; } .bxi-file:hover { border-color: currentColor; background: color-mix(in srgb, currentColor 5%, transparent); } .bxi-file input { position: absolute; inset: 0; opacity: 0; cursor: pointer; } .bxi-file:focus-within { outline: 2px solid; outline-offset: 2px; } .bxi-code { background: #fff; padding: .5rem; border-radius: .6rem; width: fit-content; } .bxi-code svg { display: block; width: 13rem; height: 13rem; max-width: 100%; }</style>
@endonce

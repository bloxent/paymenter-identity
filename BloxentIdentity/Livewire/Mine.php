<?php

namespace Paymenter\Extensions\Others\BloxentIdentity\Livewire;

use App\Livewire\Component;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentIdentity\Checks;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Door;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Link;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Proof;
use Paymenter\Extensions\Others\BloxentIdentity\Refused;
use Paymenter\Extensions\Others\BloxentIdentity\Stripe;

/** Under the account: what is asked for, how far it is, and which companies are connected. */
class Mine extends Component
{
    /** The check somebody goes on with by phone. */
    #[Locked]
    public int $phone = 0;

    #[Locked]
    public string $code = '';

    public function mount(): void
    {
        $user = Auth::user();
        $user->role_id || Checks::forCart($user)->each(fn ($check) => Checks::want($user, $check, false));
        $this->look();
    }

    public function look(): void
    {
        Proof::with('check', 'user')->where('user_id', Auth::id())->whereNotNull('outside')->get()->each(fn (Proof $one) => Stripe::look($one));
    }

    public function onPhone(int $id): void
    {
        $proof = Proof::with('check')->where('user_id', Auth::id())->findOrFail($id);
        if (! $proof->isOpen() || $proof->check->way !== 'own') {
            return;
        }
        $token = Str::random(48);
        Cache::put('bxidentity-phone-'.hash('sha256', $token), ['proof' => $proof->id], 900);
        $this->phone = $proof->id;
        $this->code = (string) preg_replace('/^<\?xml.*?\?>\s*/s', '', (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd)))->writeString(route('bxidentity.phone', $token)));
    }

    public function noPhone(): void
    {
        $this->reset('phone', 'code');
    }

    public function stripe(int $id): mixed
    {
        try {
            return $this->redirect(Stripe::start(Proof::with('check')->where('user_id', Auth::id())->findOrFail($id)));
        } catch (Refused $e) {
            $this->addError("proof$id", __('bxidentity::t.'.$e->getMessage()));

            return null;
        }
    }

    public function render()
    {
        $proofs = Proof::with('check')->where('user_id', Auth::id())->get()->filter(fn (Proof $one): bool => $one->check->on || $one->state === 'waiting')->sortBy(fn (Proof $one): int => array_search($one->state, ['again', 'open', 'waiting', 'refused', 'accepted'], true))->values();
        if ($this->phone && ! $proofs->firstWhere('id', $this->phone)?->isOpen()) {
            $this->noPhone();
        }

        return view('bxidentity::mine', ['proofs' => $proofs, 'waits' => $proofs->contains(fn (Proof $one): bool => $one->state === 'waiting' && $one->outside), 'doors' => Door::where('on', true)->orderBy('name')->get(), 'links' => Link::where('user_id', Auth::id())->get()->keyBy('door_id')])->layoutData(['title' => __('bxidentity::t.menu'), 'sidebar' => true]);
    }
}

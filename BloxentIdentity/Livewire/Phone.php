<?php

namespace Paymenter\Extensions\Others\BloxentIdentity\Livewire;

use App\Livewire\Component;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentIdentity\Entry;

/** The same form on a phone. Whoever has the code can send pictures for a quarter of an hour, and sees nothing else. */
class Phone extends Component
{
    #[Locked]
    public string $token = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        Entry::byPhone($token);
    }

    public function render()
    {
        return view('bxidentity::phone', ['proof' => Entry::byPhone($this->token)])->layoutData(['title' => __('bxidentity::t.menu')]);
    }
}

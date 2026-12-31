<?php

namespace Paymenter\Extensions\Others\BloxentIdentity;

use App\Actions\Auth\Login;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Door;
use Paymenter\Extensions\Others\BloxentIdentity\Models\File;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Proof;
use Symfony\Component\HttpFoundation\Response;

class Entry
{
    private function door(string $slug): Door
    {
        return Door::where(['slug' => $slug, 'on' => true])->firstOrFail();
    }

    /** Off to the company. */
    public function start(Request $request, string $slug): RedirectResponse
    {
        $door = $this->door($slug);
        $joins = $request->isMethod('post');
        if (Auth::check() !== $joins) {
            return redirect()->route($joins ? 'login' : 'home');
        }
        try {
            [$url, $was] = (new Oidc($door))->start(route('bxidentity.back', $door->slug));
        } catch (Refused $e) {
            return $this->no($e, $joins);
        }
        $request->session()->put('bxidentity-door', $was + ['joins' => $joins ? Auth::id() : null]);

        return redirect()->away($url);
    }

    /** And back again. */
    public function back(Request $request, string $slug): RedirectResponse
    {
        $door = $this->door($slug);
        $was = $request->session()->pull('bxidentity-door');
        $joins = (bool) ($was['joins'] ?? false);
        $code = $request->query('code');
        $state = $request->query('state');
        try {
            if (! is_array($was) || $was['door'] !== $door->id || $was['dies'] < time() || ! is_string($state) || ! hash_equals($was['state'], $state) || $was['joins'] !== Auth::id()) {
                throw new Refused('door_late');
            }
            if (! is_string($code) || $code === '' || strlen($code) > 4000) {
                throw new Refused('door_no');
            }
            $user = People::find($door, (new Oidc($door))->finish($code, $was, route('bxidentity.back', $door->slug)), $joins ? Auth::user() : null);
        } catch (Refused $e) {
            return $this->no($e, $joins);
        } catch (ValidationException $e) {
            // Something else in the shop does not want this account, for example Guard.
            return redirect()->route('login')->with('error', collect($e->errors())->flatten()->first());
        }
        if ($joins) {
            return redirect()->route('bxidentity.mine')->with('success', __('bxidentity::t.joined', ['name' => $door->name]));
        }
        $request->session()->put('bxidentity-through', $user->id);
        if ($user->tfa_secret && ! $door->second) {
            $request->session()->put('2fa', ['user_id' => $user->id, 'remember' => false, 'expires' => now()->addMinutes(5)]);

            return redirect()->route('2fa');
        }
        app(Login::class)->execute($user);

        return redirect()->intended(route('dashboard'));
    }

    private function no(Refused $e, bool $joins): RedirectResponse
    {
        return redirect()->route($joins ? 'bxidentity.mine' : 'login')->with('error', __('bxidentity::t.'.$e->getMessage()));
    }

    public function leave(string $slug): RedirectResponse
    {
        $door = Door::where('slug', $slug)->firstOrFail();
        // Whoever was made by the company has no password they know. The way over a letter stays open to them.
        $door->links()->where('user_id', Auth::id())->whereNull('role')->delete();

        return redirect()->route('bxidentity.mine');
    }

    public function hand(Request $request, int $proof): RedirectResponse
    {
        return $this->take($request, Proof::where('user_id', Auth::id())->findOrFail($proof), route('bxidentity.mine'));
    }

    /** The same from a phone nobody is signed in with. */
    public function handPhone(Request $request, string $token): RedirectResponse
    {
        $proof = self::byPhone($token);
        $back = $this->take($request, $proof, route('bxidentity.phone', $token));
        if ($proof->fresh()->state === 'waiting') {
            Cache::put('bxidentity-phone-'.hash('sha256', $token), ['proof' => $proof->id, 'done' => true], 600);
        }

        return $back;
    }

    public static function byPhone(string $token): Proof
    {
        $is = Cache::get('bxidentity-phone-'.hash('sha256', $token));

        return Proof::findOrFail(is_array($is) ? $is['proof'] : 0);
    }

    private function take(Request $request, Proof $proof, string $to): RedirectResponse
    {
        try {
            Checks::hand($proof, (array) $request->input('words', []), (array) $request->file('files', []));
        } catch (Refused $e) {
            return redirect()->to($to)->with('bxidentity-no', [$proof->id, __('bxidentity::t.'.$e->getMessage(), ['age' => $proof->check->age])]);
        }

        return redirect()->to($to);
    }

    /** One picture for the one who has to decide. Every look is written down. */
    public function file(File $file): Response
    {
        abort_unless(Auth::user()?->hasPermission('admin.bxidentity.decide'), 404);
        $bytes = Papers::bytes($file);
        abort_if($bytes === null, 404);
        if (! DB::table('ext_bxidentity_looks')->where(['proof_id' => $file->proof_id, 'user_id' => Auth::id()])->where('at', '>', now()->subMinutes(10))->exists()) {
            DB::table('ext_bxidentity_looks')->insert(['proof_id' => $file->proof_id, 'user_id' => Auth::id(), 'at' => now()]);
        }

        return response($bytes, 200, ['Content-Type' => $file->mime, 'Content-Disposition' => ($file->mime === 'application/pdf' ? 'attachment' : 'inline').'; filename="paper-'.$file->id.'.'.explode('/', $file->mime)[1].'"', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'X-Robots-Tag' => 'noindex']);
    }
}

<?php

namespace Paymenter\Extensions\Others\BloxentIdentity;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Proof;
use Throwable;

/** Lets Stripe Identity look at the document. The pictures never come here, and are deleted there afterwards. */
final class Stripe
{
    public static string $key = '';

    private const string AT = 'https://api.stripe.com/v1/identity/verification_sessions';

    public static function works(): bool
    {
        return self::$key !== '';
    }

    private static function http(): PendingRequest
    {
        return Http::withToken(self::$key)->asForm()->acceptJson()->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false]);
    }

    /** Where the customer goes on. */
    public static function start(Proof $proof): string
    {
        if (! self::works() || ! $proof->isOpen() || $proof->check->way !== 'stripe') {
            throw new Refused('not_open');
        }
        try {
            $answer = self::http()->post(self::AT, ['type' => 'document', 'options' => ['document' => ['require_live_capture' => 'true', 'require_matching_selfie' => 'true']], 'metadata' => ['proof' => $proof->id], 'return_url' => route('bxidentity.mine')]);
        } catch (Throwable $e) {
            report($e);
            throw new Refused('failed');
        }
        $url = (string) $answer->json('url');
        if (! $answer->successful() || ! str_starts_with($url, 'https://') || ! preg_match('/^vs_\w{5,120}$/D', (string) $answer->json('id'))) {
            logger()->warning('Bloxent Identity: Stripe did not start', ['status' => $answer->status(), 'code' => $answer->json('error.code')]);
            throw new Refused('failed');
        }
        $proof->update(['outside' => $answer->json('id')]);

        return $url;
    }

    /** Asks how it went. True when something has changed. */
    public static function look(Proof $proof): bool
    {
        if (! self::works() || ! $proof->outside || in_array($proof->state, ['accepted', 'refused'], true)) {
            return false;
        }
        try {
            $answer = self::http()->get(self::AT.'/'.$proof->outside, ['expand' => ['verified_outputs']]);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        if (! $answer->successful() || $answer->json('id') !== $proof->outside || (string) $answer->json('metadata.proof') !== (string) $proof->id) {
            return false;
        }
        $session = $proof->outside;
        switch ($answer->json('status')) {
            case 'verified':
                $born = $answer->json('verified_outputs.dob');
                $old = is_array($born) ? Checks::age(sprintf('%04d-%02d-%02d', $born['year'] ?? 0, $born['month'] ?? 0, $born['day'] ?? 0)) : null;
                $least = $proof->check->age;
                $young = $least && ($old === null || $old < $least);
                $proof->update(['state' => 'waiting', 'sent_at' => now()]);
                Checks::decide($proof, $young ? 'refused' : 'accepted', null, $young ? __('bxidentity::t.too_young') : null, 'Stripe');
                self::forget($session);

                return true;
            case 'processing':
                $proof->state === 'waiting' || $proof->update(['state' => 'waiting', 'sent_at' => now()]);

                return true;
            case 'requires_input':
                if (! $answer->json('last_error.code')) {
                    return false;
                }
                $proof->update(['state' => 'waiting', 'sent_at' => now()]);
                Checks::decide($proof, 'again', null, __('bxidentity::t.stripe_no'), 'Stripe');
                self::forget($session);

                return true;
            case 'canceled':
                $proof->update(['state' => 'open', 'outside' => null]);

                return true;
        }

        return false;
    }

    private static function forget(string $session): void
    {
        try {
            self::http()->post(self::AT."/$session/redact")->successful() || logger()->warning('Bloxent Identity: Stripe did not delete a finished check', ['session' => $session]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}

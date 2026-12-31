<?php

namespace Paymenter\Extensions\Others\BloxentIdentity;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Others\BloxentIdentity\Models\Door;
use Throwable;

/** OpenID Connect with a code, a proof key and a signed answer. Nothing of it is believed before it is checked. */
final class Oidc
{
    private const array SIGNS = ['RS256', 'RS384', 'RS512', 'ES256', 'ES384', 'EdDSA'];

    public function __construct(private readonly Door $door) {}

    /** Only https, or a machine in one's own network. */
    public static function fits(string $url): bool
    {
        $is = parse_url($url) ?: [];
        $host = trim(strtolower($is['host'] ?? ''), '[]');
        if ($host === '' || isset($is['user']) || isset($is['fragment'])) {
            return false;
        }
        if (($is['scheme'] ?? '') === 'https') {
            return true;
        }
        if (($is['scheme'] ?? '') !== 'http') {
            return false;
        }
        $all = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : [...(gethostbynamel($host) ?: []), ...array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6')];

        return $all !== [] && array_filter($all, fn (string $ip): bool => (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) === [];
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->withHeaders(['User-Agent' => 'Bloxent-Identity/1.0'])->connectTimeout(4)->timeout(10)->withOptions(['allow_redirects' => false]);
    }

    /** @return array<string, mixed> */
    private function get(string $url, ?string $token = null): array
    {
        if (! self::fits($url)) {
            throw new Refused('door_wrong');
        }
        try {
            $answer = $this->http()->when($token, fn ($ask) => $ask->withToken($token))->get($url);
        } catch (Throwable $e) {
            report($e);
            throw new Refused('door_away');
        }
        if (! $answer->ok() || ! is_array($answer->json())) {
            throw new Refused('door_away');
        }

        return $answer->json();
    }

    /** What the provider says about itself. @return array<string, mixed> */
    public function about(bool $new = false): array
    {
        $key = 'bxidentity-about-'.md5($this->door->issuer);
        $new && Cache::forget($key);

        return Cache::remember($key, 3600, function (): array {
            $about = $this->get(rtrim($this->door->issuer, '/').'/.well-known/openid-configuration');
            if (! is_string($about['issuer'] ?? null) || rtrim($about['issuer'], '/') !== rtrim($this->door->issuer, '/')) {
                throw new Refused('door_wrong');
            }
            foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $one) {
                if (! is_string($about[$one] ?? null) || ! self::fits($about[$one])) {
                    throw new Refused('door_wrong');
                }
            }

            return $about;
        });
    }

    /** @return array<string, \Firebase\JWT\Key> */
    private function keys(bool $new = false): array
    {
        $key = 'bxidentity-keys-'.md5($this->door->issuer);
        $new && Cache::forget($key);
        $set = Cache::remember($key, 86400, fn (): array => $this->get($this->about()['jwks_uri']));
        $set['keys'] = array_values(array_filter($set['keys'] ?? [], fn ($one): bool => is_array($one) && ($one['use'] ?? 'sig') === 'sig' && in_array($one['kty'] ?? '', ['RSA', 'EC', 'OKP'], true) && (! isset($one['alg']) || in_array($one['alg'], self::SIGNS, true))));

        return JWK::parseKeySet($set, 'RS256');
    }

    public function start(string $back): array
    {
        $about = $this->about();
        $was = ['door' => $this->door->id, 'state' => bin2hex(random_bytes(24)), 'nonce' => bin2hex(random_bytes(24)), 'proof' => rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '='), 'dies' => time() + 600];
        $url = $about['authorization_endpoint'].(str_contains($about['authorization_endpoint'], '?') ? '&' : '?').http_build_query([
            'response_type' => 'code', 'client_id' => $this->door->client, 'redirect_uri' => $back, 'scope' => $this->door->scopes,
            'state' => $was['state'], 'nonce' => $was['nonce'], 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $was['proof'], true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return [$url, $was];
    }

    /**
     * Turns the code into a person. @return array<string, mixed>
     *
     * @param  array{nonce: string, proof: string}  $was
     */
    public function finish(string $code, array $was, string $back): array
    {
        $about = $this->about();
        $secret = (string) $this->door->secret;
        $form = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $back, 'code_verifier' => $was['proof']];
        $ways = $about['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic'];
        $ask = $this->http()->asForm();
        if ($secret !== '' && in_array('client_secret_basic', $ways, true)) {
            $ask = $ask->withBasicAuth(rawurlencode($this->door->client), rawurlencode($secret));
        } else {
            $form += ['client_id' => $this->door->client] + ($secret !== '' ? ['client_secret' => $secret] : []);
        }
        try {
            $answer = $ask->post($about['token_endpoint'], $form);
        } catch (Throwable $e) {
            report($e);
            throw new Refused('door_away');
        }
        $token = $answer->json('id_token');
        if (! $answer->ok() || ! is_string($token) || strlen($token) > 32000) {
            // The reason is for the owner, and there is no secret in it.
            logger()->warning('Bloxent Identity: '.$this->door->name.' did not take the code', ['status' => $answer->status(), 'error' => mb_substr((string) (is_string($answer->json('error')) ? $answer->json('error') : ''), 0, 80)]);
            throw new Refused('door_no');
        }
        $claims = $this->read($token);
        $audience = (array) ($claims['aud'] ?? []);
        $right = rtrim((string) ($claims['iss'] ?? ''), '/') === rtrim($this->door->issuer, '/')
            && in_array($this->door->client, $audience, true) && (count($audience) === 1 || ($claims['azp'] ?? null) === $this->door->client) && ($claims['azp'] ?? $this->door->client) === $this->door->client
            && is_string($claims['nonce'] ?? null) && hash_equals($was['nonce'], $claims['nonce'])
            && isset($claims['exp']) && is_string($claims['sub'] ?? null) && $claims['sub'] !== '' && strlen($claims['sub']) <= 190;
        if (! $right) {
            throw new Refused('door_no');
        }
        $access = $answer->json('access_token');
        if ((! isset($claims['email']) || ($this->door->claim && data_get($claims, $this->door->claim) === null)) && is_string($access) && is_string($about['userinfo_endpoint'] ?? null)) {
            $more = $this->get($about['userinfo_endpoint'], $access);
            if (($more['sub'] ?? null) === $claims['sub']) {
                $claims += $more;
            }
        }

        return $claims;
    }

    /** @return array<string, mixed> */
    private function read(string $token): array
    {
        $was = JWT::$leeway;
        JWT::$leeway = 60;
        try {
            $head = json_decode((string) base64_decode(strtr(explode('.', $token)[0], '-_', '+/')), true);
            $keys = $this->keys();
            // A provider with one key only often gives it no name in the answer.
            $decode = fn (array $keys): object => JWT::decode($token, isset($head['kid']) || count($keys) !== 1 ? $keys : reset($keys));
            // Keys change now and then, sometimes under the same name. Then they are looked up again, but not all the time.
            $anew = fn (): bool => Cache::add('bxidentity-asked-'.$this->door->id, 1, 60);
            if (isset($head['kid']) && ! isset($keys[$head['kid']]) && $anew()) {
                $keys = $this->keys(true);
            }
            try {
                $read = $decode($keys);
            } catch (SignatureInvalidException $e) {
                $read = $anew() ? $decode($this->keys(true)) : throw $e;
            }

            return json_decode((string) json_encode($read), true);
        } catch (Refused $e) {
            throw $e;
        } catch (Throwable $e) {
            logger()->warning('Bloxent Identity: the answer of '.$this->door->name.' was not right', ['why' => $e->getMessage()]);
            throw new Refused('door_no');
        } finally {
            JWT::$leeway = $was;
        }
    }
}

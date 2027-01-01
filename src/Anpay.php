<?php

namespace Acindyan\Anpay;

use Acindyan\Anpay\Exceptions\ApiConnectionException;
use Acindyan\Anpay\Exceptions\ApiException;
use Acindyan\Anpay\Exceptions\InvalidRequestException;
use Acindyan\Anpay\Http\CurlTransport;
use Acindyan\Anpay\Http\Response;
use Acindyan\Anpay\Http\Transport;
use Acindyan\Anpay\Resources\CheckoutSessions;
use Acindyan\Anpay\Resources\Domains;
use Acindyan\Anpay\Resources\Gateways;
use Acindyan\Anpay\Resources\Plugins;
use Acindyan\Anpay\Resources\Refunds;

/**
 * anpay API client. Server side only: it holds a secret key.
 *
 *   $anpay = new Anpay('sk_live_…', ['base_url' => 'https://pay.example.lk']);
 *   $session = $anpay->checkoutSessions->create([...]);
 *   header('Location: '.$session->url);
 *
 * Options:
 *   base_url        anpay address (required)
 *   timeout         seconds per request (default 30)
 *   max_retries     retries on network errors, 5xx and 429 (default 2), always with the same Idempotency-Key
 *   retry_delay_ms  first retry delay, doubled each time (default 500)
 *   signing_secret  the site's webhook secret: also signs every request (X-Anpay-Signature), as anpay's high-security mode requires
 *   transport       an Acindyan\Anpay\Http\Transport (default: curl)
 */
final class Anpay
{
    public const VERSION = '0.1.0';

    public readonly CheckoutSessions $checkoutSessions;

    public readonly Domains $domains;

    public readonly Gateways $gateways;

    public readonly Plugins $plugins;

    public readonly Refunds $refunds;

    private string $baseUrl;

    private Transport $transport;

    public function __construct(private readonly string $apiKey, private readonly array $options = [])
    {
        if (! preg_match('/^(sk|pk|dk)_(live|test)_[0-9a-f]{48}$/', $apiKey)) {
            throw new InvalidRequestException('That does not look like an anpay API key (sk_live_…, sk_test_…).', 0, 'invalid_api_key');
        }
        $base = (string) ($options['base_url'] ?? '');
        if (! filter_var($base, FILTER_VALIDATE_URL)) {
            throw new InvalidRequestException('Set base_url to your anpay address, for example https://pay.example.lk.', 0, 'missing_base_url');
        }
        $this->baseUrl = rtrim($base, '/');
        $this->transport = $options['transport'] ?? new CurlTransport;
        $this->checkoutSessions = new CheckoutSessions($this);
        $this->domains = new Domains($this);
        $this->gateways = new Gateways($this);
        $this->plugins = new Plugins($this);
        $this->refunds = new Refunds($this);
    }

    public function isLive(): bool
    {
        return str_contains($this->apiKey, '_live_');
    }

    /**
     * One API call with retries. POSTs always carry an Idempotency-Key (generated
     * when not given), so a retry can never create a second checkout.
     *
     * @internal used by the resource classes
     */
    public function request(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null, array $query = []): array
    {
        $url = $this->baseUrl.'/'.ltrim($path, '/').($query ? '?'.http_build_query($query) : '');
        $json = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $headers = [
            'Authorization' => 'Bearer '.$this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => 'anpay-php/'.self::VERSION.' PHP/'.PHP_VERSION,
        ];
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($method === 'POST') {
            $headers['Idempotency-Key'] = $idempotencyKey ?? self::newIdempotencyKey();
        }

        $retries = (int) ($this->options['max_retries'] ?? 2);
        $delay = (int) ($this->options['retry_delay_ms'] ?? 500);
        for ($attempt = 0; ; $attempt++) {
            if (! empty($this->options['signing_secret'])) {
                $headers['X-Anpay-Signature'] = Webhook::signature((string) $this->options['signing_secret'], (string) $json);
            }
            try {
                $res = $this->transport->send($method, $url, $headers, $json, (int) ($this->options['timeout'] ?? 30));
            } catch (ApiConnectionException $e) {
                if ($attempt >= $retries) {
                    throw $e;
                }
                $this->pause($delay, $attempt);

                continue;
            }
            if (($res->status >= 500 || $res->status === 429) && $attempt < $retries) {
                $this->pause($delay, $attempt, $res);

                continue;
            }

            return $this->decode($res);
        }
    }

    /**
     * The customer is back on your return_url: check anpay's signature, then ask anpay
     * for the real state. Deliver only if ->isPaid(). Throws SignatureVerificationException
     * for a forged or expired link.
     */
    public function confirmReturn(array $query, string $webhookSecret): CheckoutSession
    {
        $result = ReturnResult::verify($query, $webhookSecret);

        return $this->checkoutSessions->retrieve($result->sessionId);
    }

    /** Publishable or device keys: just the status (for apps polling after the browser closes). */
    public function clientStatus(string $sessionId): array
    {
        return $this->request('GET', 'v1/client/checkout-sessions/'.rawurlencode($sessionId).'/status');
    }

    public static function newIdempotencyKey(): string
    {
        return 'anpay-php-'.bin2hex(random_bytes(16));
    }

    private function decode(Response $res): array
    {
        $data = $res->json();
        if ($res->status >= 200 && $res->status < 300) {
            return $data;
        }
        throw ApiException::from($res->status, $data);
    }

    private function pause(int $delayMs, int $attempt, ?Response $res = null): void
    {
        $retryAfter = (int) ($res?->headers['retry-after'] ?? 0);
        $ms = $retryAfter > 0 ? min($retryAfter, 30) * 1000 : $delayMs * (2 ** $attempt);
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }
}

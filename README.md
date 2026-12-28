# acindyan/anpay-php

The PHP SDK for anpay. It needs no framework, only PHP 8.1+ with `curl` and `json`. Every anpay PHP plugin (Laravel, WooCommerce, WHMCS) is built on it.

```bash
composer require acindyan/anpay-php
```

## Take a payment

```php
use Acindyan\Anpay\Anpay;

$anpay = new Anpay(getenv('ANPAY_SECRET_KEY'), ['base_url' => 'https://pay.example.lk']);

$session = $anpay->checkoutSessions->create([
    'amount' => 150000,                 // minor units: LKR 1,500.00
    'currency' => 'LKR',
    'description' => 'Order #1001: 2 × T-shirt',
    'return_url' => 'https://shop.example.lk/anpay/return',  // must be on the site's allowlist
    'customer_ref' => '1001',
    'customer' => ['first_name' => 'Asha', 'last_name' => 'Perera', 'email' => 'asha@example.com', 'phone' => '+94771234567'],
    // Optional: shown on anpay's checkout and receipt (never sent to a gateway). Must add up to amount,
    // so LineItems::fit() absorbs small rounding or returns null (then leave line_items out).
    'line_items' => \Acindyan\Anpay\LineItems::fit([
        ['name' => 'T-shirt', 'quantity' => 2, 'unit_amount' => 60000],
        ['name' => 'Delivery', 'unit_amount' => 40000],
        ['name' => 'Discount', 'unit_amount' => -10000],
    ], 150000),
], idempotencyKey: 'order-1001');       // same key = same checkout, even if you retry

header('Location: '.$session->url);
```

## When the customer comes back

```php
$session = $anpay->confirmReturn($_GET, getenv('ANPAY_WEBHOOK_SECRET'));
if ($session->isPaid()) { /* mark order 1001 paid */ }
elseif ($session->isOfflinePending()) { /* "we'll confirm once the bank slip is checked" */ }
```

The return link is signed, but never treat it as proof on its own. `confirmReturn()` checks the signature and then asks anpay for the real state.

## Webhooks (the reliable way to hear about payments)

```php
use Acindyan\Anpay\Webhook;
use Acindyan\Anpay\Exceptions\SignatureVerificationException;

try {
    $event = Webhook::constructEvent(file_get_contents('php://input'), $_SERVER['HTTP_X_ANPAY_SIGNATURE'] ?? null, getenv('ANPAY_WEBHOOK_SECRET'));
} catch (SignatureVerificationException) {
    http_response_code(400); exit;
}
if ($event->type === 'checkout.paid') {
    $s = $event->session();     // $s->customerRef === '1001'
}
http_response_code(200);
```

- **Repeats:** an event can arrive more than once, so store `$event->id` and ignore repeats.
- **Retries:** anpay retries for about 3 days until it gets a 2xx response.

## Other calls

```php
$anpay->checkoutSessions->retrieve('cs_…');
$anpay->checkoutSessions->cancel('cs_…');          // unpaid only
$anpay->gateways->available(150000, 'LKR');        // what the customer would be offered
\Acindyan\Anpay\Money::toMinor('1500.00', 'LKR');  // 150000
```

## Errors

Everything the SDK throws extends `Acindyan\Anpay\Exceptions\AnpayException`.

| Exception | When |
|---|---|
| `InvalidRequestException` | 400 / 422. See `$e->fields` for per-field messages. |
| `AuthenticationException` | 401: bad or revoked key, or bad request signature |
| `PermissionException` | 403 |
| `NotFoundException` | 404 |
| `ConflictException` | 409, for example cancelling a paid session |
| `IdempotencyException` | 409: the same key was used with a different request |
| `RateLimitException` | 429 |
| `ApiConnectionException` | anpay could not be reached |
| `SignatureVerificationException` | A webhook or return link is forged or expired |

Network errors, 5xx and 429 responses are retried twice with back-off (`max_retries`, `retry_delay_ms`). POST retries always reuse the same `Idempotency-Key`.

## Options

| Option | Default | Meaning |
|---|---|---|
| `base_url` | (required) | Your anpay address |
| `timeout` | 30 | Seconds per request |
| `max_retries` | 2 | Retries on network errors, 5xx and 429 |
| `retry_delay_ms` | 500 | First delay, doubled each retry |
| `signing_secret` | none | The site's webhook secret. Set it to sign every request, which anpay's high-security mode requires. |
| `transport` | curl | An `Acindyan\Anpay\Http\Transport`, for tests or your own HTTP stack |

**Security:** never put a secret key (`sk_…`) in a browser, mobile app or desktop app. Create checkouts on your server.

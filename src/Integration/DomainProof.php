<?php

namespace Acindyan\Anpay\Integration;

use Acindyan\Anpay\Anpay;

/**
 * Proves the shop's domain to anpay (the business's Verification › 4. Domains) without a DNS record:
 * the plugin gets the code with its secret key, serves it at https://<domain>/.well-known/anpay-verify.txt
 * (and writes that file where the web server can serve it), then asks anpay to fetch it.
 *
 *   $state = DomainProof::sync($anpay, fn (string $proof) => save_option('anpay_domain_proof', $proof), $webRoot);
 *   // on every request, before the platform's routing:
 *   DomainProof::serve($_SERVER['REQUEST_URI'] ?? '', get_option('anpay_domain_proof'));
 */
final class DomainProof
{
    public const PATH = '/.well-known/anpay-verify.txt';

    /**
     * Gets the code, saves it ($save), writes the file under $webRoot when given, and asks anpay to check.
     * Never throws: a failure comes back as ['error' => message].
     *
     * @param  callable(string): void  $save
     * @return array{proof?: string, domains?: list<array{domain: string, verified: bool, method: ?string, checked_at: ?string, error: ?string}>, file?: ?string, error?: string}
     */
    public static function sync(Anpay $anpay, callable $save, ?string $webRoot = null): array
    {
        try {
            $v = $anpay->domains->verification();
            $proof = (string) ($v['proof'] ?? '');
            if (! preg_match('/^anpay-verify=[a-z0-9]{16,64}$/', $proof)) {
                return ['error' => 'anpay sent no verification code.'];
            }
            $save($proof);
            $file = $webRoot !== null ? self::write($webRoot, $proof) : null;
            if (array_filter((array) ($v['domains'] ?? []), fn ($d) => empty($d['verified'])) !== []) {
                $v = $anpay->domains->check();
            }

            return ['proof' => $proof, 'domains' => (array) ($v['domains'] ?? []), 'file' => $file];
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Writes <webRoot>/.well-known/anpay-verify.txt. Returns null when written, else why not
     * (the plugin still serves the code itself where the platform routes that address to PHP).
     */
    public static function write(string $webRoot, string $proof): ?string
    {
        $dir = rtrim($webRoot, '/\\').'/.well-known';
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true)) {
            return 'Could not create '.$dir.'.';
        }
        $file = $dir.'/anpay-verify.txt';
        if (is_file($file) && trim((string) @file_get_contents($file)) === $proof) {
            return null;
        }

        return @file_put_contents($file, $proof."\n") === false ? 'Could not write '.$file.'.' : null;
    }

    /**
     * Answers GET /.well-known/anpay-verify.txt with the saved code and returns true (the caller then stops),
     * or returns false for any other address or when there is no code yet.
     */
    public static function serve(string $requestUri, ?string $proof): bool
    {
        $path = (string) parse_url($requestUri, PHP_URL_PATH);
        if ($proof === null || $proof === '' || ! str_ends_with($path, self::PATH) || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return false;
        }
        if (! headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo $proof;

        return true;
    }

    /** One line for a settings page: which domains are verified, and what is still needed. */
    public static function summary(array $state): string
    {
        if (isset($state['error'])) {
            return 'Domain check failed: '.$state['error'];
        }
        $domains = (array) ($state['domains'] ?? []);
        if ($domains === []) {
            return 'No domains on this site in anpay yet.';
        }
        $ok = array_column(array_filter($domains, fn ($d) => ! empty($d['verified'])), 'domain');
        $no = array_column(array_filter($domains, fn ($d) => empty($d['verified'])), 'domain');

        return ($ok ? 'Verified: '.implode(', ', $ok).'.' : '')
            .($no ? ($ok ? ' ' : '').'Not verified yet: '.implode(', ', $no).'. anpay could not read '.self::PATH.' on '.(count($no) > 1 ? 'them' : 'it')
                .'. Check that the address opens in a browser, or add the DNS TXT record shown under Verification in anpay.' : '');
    }
}

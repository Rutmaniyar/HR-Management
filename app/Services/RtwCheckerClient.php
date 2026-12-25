<?php

namespace App\Services;

use RuntimeException;

/** One contract boundary for UK RTW Checker or a future compatible provider. */
final class RtwCheckerClient
{
    private const KEY_HEADER = 'X-UKRTWAPI-SECRET';
    private ?\Closure $transport;

    public function __construct(private string $baseUrl, private string $apiKey, ?callable $transport = null)
    {
        $this->baseUrl = self::validBaseUrl($baseUrl);
        $this->transport = $transport ? \Closure::fromCallable($transport) : null;
    }

    public static function validBaseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || $host === '' || !str_contains($host, '.')
            || filter_var($host, FILTER_VALIDATE_IP)
            || !preg_match('/^[a-z0-9.-]+$/D', $host)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || str_contains($host, '..')) {
            throw new RuntimeException('Enter a public HTTPS API base URL without credentials, query, or fragment.');
        }
        return $url;
    }

    public function check(string $type, array $payload): array
    {
        $path = match ($type) {
            'rtw' => '/v2/rtw',
            'immigration' => '/immigration',
            default => throw new RuntimeException('Unsupported check type.'),
        };
        $url = $this->baseUrl . $path;
        $json = json_encode($payload + ['include_pdf' => true], JSON_THROW_ON_ERROR);
        [$httpStatus, $body] = $this->transport
            ? ($this->transport)($url, [self::KEY_HEADER . ': ' . $this->apiKey, 'Content-Type: application/json'], $json)
            : $this->post($url, $json);
        if ($httpStatus !== 200) {
            throw new RuntimeException('Provider returned HTTP ' . (int) $httpStatus . '.');
        }
        if (!is_string($body) || strlen($body) > 18 * 1024 * 1024) {
            throw new RuntimeException('Provider response exceeded the size limit.');
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded) || !is_array($decoded['status'] ?? null) || !is_string($decoded['status']['outcome'] ?? null)) {
            throw new RuntimeException('Provider returned an invalid response.');
        }
        return $decoded['status'];
    }

    private function post(string $url, string $json): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL is required for Right to Work checks.');
        }
        $host = (string) parse_url($this->baseUrl, PHP_URL_HOST);
        $addresses = gethostbynamel($host) ?: [];
        $ip = null;
        foreach ($addresses as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                $ip = $candidate;
                break;
            }
        }
        if ($ip === null) {
            throw new RuntimeException('Provider hostname did not resolve to a public address.');
        }

        $body = '';
        $tooLarge = false;
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => [self::KEY_HEADER . ': ' . $this->apiKey, 'Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_RESOLVE => [$host . ':443:' . $ip],
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > 18 * 1024 * 1024) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $timedOut = curl_errno($curl) === CURLE_OPERATION_TIMEDOUT;
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($tooLarge) {
            throw new RuntimeException('Provider response exceeded the size limit.');
        }
        if ($timedOut) {
            throw new RuntimeException('Provider timed out. Confirm whether the check completed with the provider.');
        }
        if ($ok === false) {
            throw new RuntimeException('Provider connection failed.');
        }
        return [$status, $body];
    }
}

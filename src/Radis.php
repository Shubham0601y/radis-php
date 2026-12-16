<?php

declare(strict_types=1);

namespace Radis;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use JsonException;
use Radis\Exceptions\RadisError;
use Radis\Exceptions\RadisNetworkError;
use InvalidArgumentException;
use Throwable;

/**
 * Remote client for the Radis cache API.
 *
 * TTL values are seconds. A TTL of 0 means no expiration.
 * This SDK communicates with the Radis API; it does not run a local cache.
 */
class Radis
{
    private Client $http;
    private string $clientKey;
    private string $baseUrl;

    public function __construct(
        string $clientKey,
        float $timeout = Config::DEFAULT_TIMEOUT,
        array $headers = []
    ) {
        if (trim($clientKey) === '') {
            throw new InvalidArgumentException('Radis requires a non-empty client key.');
        }

        if (!is_finite($timeout) || $timeout <= 0) {
            throw new InvalidArgumentException('timeout must be a positive number of seconds.');
        }

        $this->clientKey = $clientKey;
        $this->baseUrl = rtrim(Config::API_BASE_URL, '/') . Config::API_PATH;

        $this->http = new Client([
            'timeout' => $timeout,
            'connect_timeout' => min($timeout, 5.0),
            'http_errors' => false,
            'headers' => array_merge([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'x-client-key' => $this->clientKey,
            ], $headers),
        ]);
    }

    /**
     * Send an API request and return its decoded JSON payload.
     *
     * @throws RadisError
     * @throws RadisNetworkError
     */
    private function request(string $path, string $method = 'GET', ?array $body = null): array
    {
        try {
            $options = [];
            if ($body !== null) {
                $options['json'] = $body;
            }

            $response = $this->http->request($method, $this->baseUrl . $path, $options);
            $status = $response->getStatusCode();
            $raw = (string) $response->getBody();

            try {
                $payload = $raw !== '' ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [];
            } catch (JsonException) {
                $payload = ['message' => $raw];
            }

            if (!is_array($payload)) {
                $payload = ['data' => $payload];
            }

            if ($status < 200 || $status >= 300 || (($payload['success'] ?? null) === false)) {
                throw new RadisError(
                    (string) ($payload['message'] ?? 'Radis request failed'),
                    $status,
                    $payload
                );
            }

            return $payload;
        } catch (RadisError $error) {
            throw $error;
        } catch (GuzzleException $error) {
            throw new RadisNetworkError('Unable to reach the Radis API: ' . $error->getMessage(), null, null, $error);
        } catch (Throwable $error) {
            throw new RadisNetworkError('Unable to complete the Radis request.', null, null, $error);
        }
    }

    private function data(array $payload, mixed $default = null): mixed
    {
        return array_key_exists('data', $payload) ? $payload['data'] : $default;
    }

    private function validateKey(string $key): void
    {
        if ($key === '') {
            throw new InvalidArgumentException('key must be a non-empty string.');
        }
    }

    private function validateKeys(array $keys): void
    {
        if ($keys === []) {
            throw new InvalidArgumentException('keys must be a non-empty array.');
        }

        foreach ($keys as $key) {
            if (!is_string($key)) {
                throw new InvalidArgumentException('Every key must be a string.');
            }
            $this->validateKey($key);
        }
    }

    private function validateTtl(int $ttl): void
    {
        if ($ttl < 0) {
            throw new InvalidArgumentException('ttl must be a non-negative integer in seconds.');
        }
    }

    public function set(string $key, mixed $value, int $ttl = 0): mixed
    {
        $this->validateKey($key);
        $this->validateTtl($ttl);
        $result = $this->request('/set', 'POST', [
            'key' => $key,
            'value' => $value,
            'ttl' => $ttl,
        ]);

        return $this->data($result, true);
    }

    /** Return the cached value, or null when the key is missing. */
    public function get(string $key): mixed
    {
        $result = $this->getWithMetadata($key);
        return $result['value'] ?? null;
    }

    /** Return ['key' => ..., 'value' => ..., 'ttl' => ...], or null when missing. */
    public function getWithMetadata(string $key): ?array
    {
        $this->validateKey($key);
        $result = $this->request('/get/' . rawurlencode($key));
        $data = $this->data($result);

        return is_array($data) ? $data : null;
    }

    public function del(string $key): bool
    {
        $this->validateKey($key);
        return (bool) $this->data(
            $this->request('/delete/' . rawurlencode($key), 'DELETE'),
            false
        );
    }

    public function delete(string $key): bool
    {
        return $this->del($key);
    }

    public function exists(string $key): bool
    {
        $this->validateKey($key);
        return (bool) $this->data($this->request('/exists/' . rawurlencode($key)), false);
    }

    public function type(string $key): string
    {
        $this->validateKey($key);
        return (string) $this->data($this->request('/type/' . rawurlencode($key)), 'none');
    }

    /** Remaining TTL in seconds: null=missing, 0=no expiration, positive=seconds remaining. */
    public function ttl(string $key): ?int
    {
        $this->validateKey($key);
        $value = $this->data($this->request('/ttl/' . rawurlencode($key)));

        return $value === null ? null : (int) $value;
    }

    public function persist(string $key): bool
    {
        $this->validateKey($key);
        return (bool) $this->data($this->request('/persist', 'POST', ['key' => $key]), false);
    }

    public function rename(string $key, string $newKey): bool
    {
        $this->validateKey($key);
        $this->validateKey($newKey);
        return (bool) $this->data(
            $this->request('/rename', 'POST', ['key' => $key, 'newKey' => $newKey]),
            false
        );
    }

    public function copy(string $key, string $newKey): bool
    {
        $this->validateKey($key);
        $this->validateKey($newKey);
        return (bool) $this->data(
            $this->request('/copy', 'POST', ['key' => $key, 'newKey' => $newKey]),
            false
        );
    }

    /** Set multiple key/value pairs using one TTL. */
    public function mset(array $values, int $ttl = 0): bool
    {
        if ($values === []) {
            throw new InvalidArgumentException('values must be a non-empty associative array.');
        }

        foreach (array_keys($values) as $key) {
            if (!is_string($key)) {
                throw new InvalidArgumentException('Every mset key must be a string.');
            }
            $this->validateKey($key);
        }

        $this->validateTtl($ttl);

        return (bool) $this->data(
            $this->request('/set-multiple', 'POST', ['values' => $values, 'ttl' => $ttl]),
            false
        );
    }

    /** Return the API's array of records for the requested keys. */
    public function mget(array $keys): array
    {
        $this->validateKeys($keys);
        $data = $this->data($this->request('/get-multiple', 'POST', ['keys' => $keys]), []);

        return is_array($data) ? $data : [];
    }

    /** Return the number of deleted keys. */
    public function mdel(array $keys): int
    {
        $this->validateKeys($keys);
        return (int) $this->data(
            $this->request('/delete-multiple', 'DELETE', ['keys' => $keys]),
            0
        );
    }

    public function expireMultiple(array $keys, int $ttl): bool
    {
        $this->validateKeys($keys);
        $this->validateTtl($ttl);

        if ($ttl === 0) {
            throw new InvalidArgumentException('ttl must be greater than 0 for expireMultiple.');
        }

        return (bool) $this->data(
            $this->request('/expire-multiple', 'POST', ['keys' => $keys, 'ttl' => $ttl]),
            false
        );
    }

    /** Return all entries for the current tenant, as provided by the API. */
    public function entries(): array
    {
        $data = $this->data($this->request('/entries'), []);
        return is_array($data) ? $data : [];
    }
}
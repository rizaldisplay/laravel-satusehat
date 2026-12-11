<?php

namespace App\Services\Bpjs;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Token untuk web service yang dipanggil Mobile JKN (header x-token + x-username).
 */
class MobileJknAuth
{
    public function __construct(protected array $config) {}

    public function configured(): bool
    {
        return filled($this->config['username']) && filled($this->config['password']);
    }

    public function attempt(?string $username, ?string $password): ?string
    {
        if (! $this->configured()
            || ! hash_equals((string) $this->config['username'], (string) $username)
            || ! hash_equals((string) $this->config['password'], (string) $password)) {
            return null;
        }

        $token = Str::random(64);
        Cache::put($this->key($token), $username, $this->config['token_ttl']);

        return $token;
    }

    public function check(?string $token, ?string $username): bool
    {
        if (! $token || ! $username) {
            return false;
        }

        $owner = Cache::get($this->key($token));

        return $owner !== null && hash_equals((string) $owner, $username);
    }

    protected function key(string $token): string
    {
        return 'mobilejkn:token:'.hash('sha256', $token);
    }
}

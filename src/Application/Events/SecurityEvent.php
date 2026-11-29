<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Events;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Services\ClientIp\IpRange;

/**
 * One security-relevant event (a failed login, a block, a settings change). Immutable, and
 * normalized on construction so every destination stores the same values. Secrets never get in:
 * context is an allowlist of known keys (not a blocklist of secret-looking names), with scalar
 * values only, and its JSON is capped at MAX_CONTEXT_BYTES. Add a key here, with a test, before
 * recording it; a settings change must never put a secret setting's value in old/new.
 */
final class SecurityEvent
{
    public const CHANNELS = ['wp-login', 'xmlrpc', 'rest'];

    public const MAX_TYPE_LENGTH = 40;
    public const MAX_USERNAME_LENGTH = 60;
    public const MAX_USER_AGENT_LENGTH = 255;
    public const MAX_CONTEXT_ENTRIES = 20;
    public const MAX_CONTEXT_VALUE_LENGTH = 255;
    public const MAX_CONTEXT_BYTES = 4096;
    public const CONTEXT_KEYS = [
        'attempts',
        'max_attempts',
        'window_seconds',
        'reason',
        'setting',
        'old',
        'new',
        'enabled',
        'source',
        'by_user_id',
        'added',
        'removed',
        'app_password',
        'format',
        'rows',
    ];

    public readonly ?int $id;
    /** The site (blog ID) the event happened on; 1 on a single site. */
    public readonly int $siteId;
    public readonly int $occurredAt;
    public readonly string $ip;
    public readonly string $username;
    public readonly ?int $userId;
    public readonly string $userAgent;
    public readonly string $channel;
    /** @var array<string, scalar|null> */
    public readonly array $context;

    /**
     * @param array<mixed> $context
     */
    public function __construct(
        public readonly SecurityEventType $type,
        int $occurredAt,
        string $ip = '',
        string $username = '',
        ?int $userId = null,
        string $userAgent = '',
        string $channel = '',
        array $context = [],
        ?int $id = null,
        int $siteId = 1
    ) {
        $this->id = $id;
        $this->siteId = max(1, $siteId);
        $this->occurredAt = max(0, $occurredAt);
        $this->ip = IpRange::normalize($ip) ?? '';
        $this->username = self::clean($username, self::MAX_USERNAME_LENGTH);
        $this->userId = $userId !== null && $userId > 0 ? $userId : null;
        $this->userAgent = self::clean($userAgent, self::MAX_USER_AGENT_LENGTH);
        $this->channel = in_array($channel, self::CHANNELS, true) ? $channel : '';
        $this->context = self::cleanContext($context);
    }

    public function severity(): string
    {
        return $this->type->severity();
    }

    public function withIp(string $ip): self
    {
        return new self(
            $this->type,
            $this->occurredAt,
            $ip,
            $this->username,
            $this->userId,
            $this->userAgent,
            $this->channel,
            $this->context,
            $this->id,
            $this->siteId
        );
    }

    public function withId(int $id): self
    {
        return new self(
            $this->type,
            $this->occurredAt,
            $this->ip,
            $this->username,
            $this->userId,
            $this->userAgent,
            $this->channel,
            $this->context,
            $id,
            $this->siteId
        );
    }

    private static function clean(string $value, int $maxLength): string
    {
        $value = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $value);

        return mb_substr(trim($value), 0, $maxLength);
    }

    /**
     * @param array<mixed> $context
     * @return array<string, scalar|null>
     */
    private static function cleanContext(array $context): array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            if (count($clean) >= self::MAX_CONTEXT_ENTRIES) {
                break;
            }
            if (!in_array($key, self::CONTEXT_KEYS, true)) {
                continue;
            }
            if (is_string($value)) {
                $clean[$key] = self::clean($value, self::MAX_CONTEXT_VALUE_LENGTH);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            }
        }

        // Escaping can multiply the size (a quote becomes \", é becomes \u00e9): drop the last
        // entries until the encoded form fits.
        while ($clean !== [] && strlen((string) json_encode($clean)) > self::MAX_CONTEXT_BYTES) {
            array_pop($clean);
        }

        return $clean;
    }
}

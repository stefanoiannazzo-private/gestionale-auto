<?php

namespace App\Services\Publishing\Channels;

final class ChannelResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $message,
        public readonly ?string $externalId = null,
        public readonly ?string $externalUrl = null,
        public readonly bool $retryable = true,
    ) {}

    public static function ok(string $message, ?string $externalId = null, ?string $externalUrl = null): self
    {
        return new self(true, $message, $externalId, $externalUrl);
    }

    public static function failed(string $message, bool $retryable = true): self
    {
        return new self(false, $message, retryable: $retryable);
    }
}

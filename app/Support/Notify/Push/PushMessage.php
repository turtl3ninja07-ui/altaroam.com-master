<?php

namespace App\Support\Notify\Push;

/** What a push shows: title, body, deep-link data and the app badge count. */
final class PushMessage
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
        public readonly ?int $badge = null,
    ) {}
}

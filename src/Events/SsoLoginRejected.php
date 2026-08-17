<?php

namespace Inb\SsoGoogle\Events;

use Illuminate\Foundation\Events\Dispatchable;

class SsoLoginRejected
{
    use Dispatchable;

    public function __construct(
        public readonly string $email,
        public readonly string $reason,
    ) {}
}

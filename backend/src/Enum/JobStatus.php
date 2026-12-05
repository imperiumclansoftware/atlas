<?php

declare(strict_types=1);

namespace App\Enum;

enum JobStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isActive(): bool
    {
        return self::Queued === $this || self::Running === $this;
    }
}

<?php

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Site\Service;

/** Safe category for the user-facing warning; details stay in the server log. */
final class ProfileSyncException extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
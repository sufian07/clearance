<?php

declare(strict_types=1);

namespace App\Filing;

use Symfony\Component\Uid\Uuid;

final readonly class CheckSubmission
{
    public function __construct(public Uuid $submissionId)
    {
    }
}

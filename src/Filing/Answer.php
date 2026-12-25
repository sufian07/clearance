<?php

declare(strict_types=1);

namespace App\Filing;

final readonly class Answer
{
    public function __construct(
        public AnswerKind $kind,
        public ?string $reference = null,
        public ?string $detail = null,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Invoice;

use Symfony\Component\Uid\Uuid;

final class DuplicateInvoice extends \RuntimeException
{
    public function __construct(public readonly Uuid $existingId)
    {
        parent::__construct('This supplier already has a different invoice with this number.');
    }
}

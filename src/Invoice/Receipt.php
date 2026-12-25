<?php

declare(strict_types=1);

namespace App\Invoice;

use App\Entity\Invoice;

final readonly class Receipt
{
    public function __construct(public Invoice $invoice, public bool $created)
    {
    }
}

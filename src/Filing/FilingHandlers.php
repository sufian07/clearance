<?php

declare(strict_types=1);

namespace App\Filing;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

final readonly class FilingHandlers
{
    public function __construct(private InvoiceFiler $filer)
    {
    }

    #[AsMessageHandler]
    public function submit(SubmitInvoice $message): void
    {
        $this->filer->file($message->invoiceId);
    }

    #[AsMessageHandler]
    public function check(CheckSubmission $message): void
    {
        $this->filer->check($message->submissionId);
    }
}

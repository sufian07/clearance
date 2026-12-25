<?php

declare(strict_types=1);

namespace App\Invoice;

use App\Entity\Invoice;
use Psr\Clock\ClockInterface;
use Symfony\Component\Workflow\Attribute\AsCompletedListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/** Every transition leaves a history row, wherever in the code it was triggered. */
final readonly class HistoryRecorder
{
    public function __construct(private ClockInterface $clock)
    {
    }

    #[AsCompletedListener(workflow: 'invoice')]
    public function __invoke(CompletedEvent $event): void
    {
        $invoice = $event->getSubject();
        $transition = $event->getTransition();
        \assert($invoice instanceof Invoice && null !== $transition);
        $reason = $event->getContext()['reason'] ?? null;

        $invoice->recordChange(
            $transition->getFroms()[0],
            $transition->getTos()[0],
            \is_string($reason) ? mb_substr($reason, 0, 500) : null,
            $this->clock->now(),
        );
    }
}

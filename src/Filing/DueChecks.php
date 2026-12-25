<?php

declare(strict_types=1);

namespace App\Filing;

use App\Entity\Submission;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/** Every 10 seconds, queues a status check for each submission that is due one. */
#[AsPeriodicTask(frequency: 10)]
final readonly class DueChecks
{
    public function __construct(
        private EntityManagerInterface $em,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(): int
    {
        return $this->em->wrapInTransaction(function (): int {
            $now = $this->clock->now();
            /** @var list<Submission> $due */
            $due = $this->em->createQuery('SELECT s FROM App\Entity\Submission s WHERE s.nextCheckAt <= :now ORDER BY s.nextCheckAt')
                ->setParameter('now', $now, 'datetime_immutable')
                ->setMaxResults(100)
                ->getResult();
            foreach ($due as $submission) {
                // Push it back first, so the next run does not queue it a second time.
                $submission->postponeCheck($now->modify('+1 minute'));
                $this->bus->dispatch(new CheckSubmission($submission->id));
            }

            return \count($due);
        });
    }
}

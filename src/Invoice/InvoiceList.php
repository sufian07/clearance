<?php

declare(strict_types=1);

namespace App\Invoice;

use App\Entity\Invoice;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class InvoiceList
{
    public const int PAGE = 50;

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * Newest first. IDs are UUIDv7, which sort by time, so the last ID on a page is
     * the cursor for the next one.
     *
     * @return list<Invoice>
     */
    public function page(?InvoiceStatus $status, ?Uuid $before): array
    {
        $query = $this->em->createQueryBuilder()->select('i')->from(Invoice::class, 'i')
            ->orderBy('i.id', 'DESC')->setMaxResults(self::PAGE);
        if (null !== $status) {
            $query->andWhere('i.status = :status')->setParameter('status', $status);
        }
        if (null !== $before) {
            $query->andWhere('i.id < :before')->setParameter('before', $before, 'uuid');
        }

        return array_values($query->getQuery()->getResult());
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $rows = $this->em->createQuery('SELECT i.status AS status, COUNT(i.id) AS total FROM App\Entity\Invoice i GROUP BY i.status')->getArrayResult();
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['status']->value] = (int) $row['total'];
        }

        return $counts;
    }
}

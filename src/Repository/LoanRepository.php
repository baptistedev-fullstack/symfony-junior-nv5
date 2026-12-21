<?php

namespace App\Repository;

use App\Dto\LoanFilter;
use App\Entity\Book;
use App\Entity\Loan;
use App\Library\LoanStatus;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\DatePoint;

/**
 * @extends IntegerIdRepository<Loan>
 */
class LoanRepository extends IntegerIdRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    /**
     * Le statut est calculé comme Loan::status() : en retard quand l'échéance est passée à l'heure $now.
     *
     * @return Paginator<Loan>
     */
    public function paginate(LoanFilter $filter, DatePoint $now): Paginator
    {
        $qb = $this->createQueryBuilder('l')
            ->addSelect('b')
            ->join('l.book', 'b')
            ->orderBy('l.id')
            ->setFirstResult($filter->offset())
            ->setMaxResults($filter->limit);
        match ($filter->status) {
            LoanStatus::Returned => $qb->andWhere('l.returnedAt IS NOT NULL'),
            LoanStatus::Overdue => $qb->andWhere('l.returnedAt IS NULL AND l.dueAt < :now')->setParameter('now', $now),
            LoanStatus::Ongoing => $qb->andWhere('l.returnedAt IS NULL AND l.dueAt >= :now')->setParameter('now', $now),
            null => null,
        };

        return new Paginator($qb);
    }

    /**
     * Les emprunts non rendus, en cours ou en retard.
     */
    public function countOngoingFor(Book $book): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->andWhere('l.book = :book')
            ->andWhere('l.returnedAt IS NULL')
            ->setParameter('book', $book)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function hasOngoingLoans(Book $book): bool
    {
        return $this->countOngoingFor($book) > 0;
    }
}

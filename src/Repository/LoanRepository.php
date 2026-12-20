<?php

namespace App\Repository;

use App\Entity\Book;
use App\Entity\Loan;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Loan>
 */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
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

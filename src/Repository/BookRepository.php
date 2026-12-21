<?php

namespace App\Repository;

use App\Dto\BookFilter;
use App\Entity\Author;
use App\Entity\Book;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends IntegerIdRepository<Book>
 */
class BookRepository extends IntegerIdRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Book::class);
    }

    /**
     * @return Paginator<Book>
     */
    public function paginate(BookFilter $filter): Paginator
    {
        $qb = $this->createQueryBuilder('b')
            ->addSelect('a')
            ->join('b.author', 'a')
            ->orderBy('b.id')
            ->setFirstResult($filter->offset())
            ->setMaxResults($filter->limit);
        if (null !== $filter->genre) {
            $qb->andWhere('b.genre = :genre')->setParameter('genre', $filter->genre);
        }
        if (null !== $filter->authorId) {
            $qb->andWhere('a.id = :authorId')->setParameter('authorId', $filter->authorId);
        }
        if (null !== $filter->year) {
            $qb->andWhere('b.year = :year')->setParameter('year', $filter->year);
        }

        return new Paginator($qb);
    }

    /**
     * Verrouille la ligne du livre jusqu'à la fin de la transaction en cours (SELECT … FOR UPDATE) et relit le livre.
     * Un emprunt et une suppression du même livre passent ainsi l'un après l'autre : chacun voit les emprunts de l'autre.
     */
    public function lockForWriting(Book $book): void
    {
        $this->getEntityManager()->refresh($book, LockMode::PESSIMISTIC_WRITE);
    }

    public function existsForAuthor(Author $author): bool
    {
        return $this->count(['author' => $author]) > 0;
    }

    public function findOneByIsbn(string $isbn): ?Book
    {
        return $this->findOneBy(['isbn' => $isbn]);
    }
}

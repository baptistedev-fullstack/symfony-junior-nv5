<?php

namespace App\Repository;

use App\Dto\BookFilter;
use App\Entity\Author;
use App\Entity\Book;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Book>
 */
class BookRepository extends ServiceEntityRepository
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

    public function existsForAuthor(Author $author): bool
    {
        return $this->count(['author' => $author]) > 0;
    }

    public function findOneByIsbn(string $isbn): ?Book
    {
        return $this->findOneBy(['isbn' => $isbn]);
    }
}

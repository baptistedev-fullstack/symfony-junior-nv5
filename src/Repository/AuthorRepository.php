<?php

namespace App\Repository;

use App\Api\PaginationQuery;
use App\Entity\Author;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Author>
 */
class AuthorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Author::class);
    }

    /**
     * @return Paginator<Author>
     */
    public function paginate(PaginationQuery $query): Paginator
    {
        return new Paginator($this->createQueryBuilder('a')
            ->orderBy('a.id')
            ->setFirstResult($query->offset())
            ->setMaxResults($query->limit));
    }
}

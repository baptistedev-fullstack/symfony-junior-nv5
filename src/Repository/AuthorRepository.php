<?php

namespace App\Repository;

use App\Api\PaginationQuery;
use App\Entity\Author;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends IntegerIdRepository<Author>
 */
class AuthorRepository extends IntegerIdRepository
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

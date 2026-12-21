<?php

namespace App\Dto;

use App\Api\PaginationQuery;
use App\Library\Genre;
use App\Repository\Int4;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Filtres de GET /api/books : pagination, genre, auteur, année.
 * Lu avec skip_invalid_attributes : un filtre inutilisable (?genre=manga, ?year=abc) est ignoré, pas refusé.
 * Un nombre hors de la colonne integer (?authorId=2147483648) est refusé en 400, comme une limite hors bornes :
 * PostgreSQL ne saurait pas le comparer.
 */
final class BookFilter extends PaginationQuery
{
    public function __construct(
        int $page = 1,
        int $limit = 20,
        public ?Genre $genre = null,
        #[Assert\Range(min: Int4::MIN, max: Int4::MAX)]
        public ?int $authorId = null,
        #[Assert\Range(min: Int4::MIN, max: Int4::MAX)]
        public ?int $year = null,
    ) {
        parent::__construct($page, $limit);
    }
}

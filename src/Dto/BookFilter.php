<?php

namespace App\Dto;

use App\Api\PaginationQuery;
use App\Library\Genre;

/**
 * Filtres de GET /api/books : pagination, genre, auteur, année.
 * Lu avec skip_invalid_attributes : un filtre inutilisable (?genre=manga, ?year=abc) est ignoré, pas refusé.
 */
final class BookFilter extends PaginationQuery
{
    public function __construct(
        int $page = 1,
        int $limit = 20,
        public ?Genre $genre = null,
        public ?int $authorId = null,
        public ?int $year = null,
    ) {
        parent::__construct($page, $limit);
    }
}

<?php

namespace App\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Pagination lue dans la query string (?page=2&limit=10) par #[MapQueryString].
 */
class PaginationQuery
{
    public const int MAX_PAGE = 1_000_000;

    public function __construct(
        // La borne haute évite un dépassement d'entier dans offset() : une 400 plutôt qu'une 500.
        #[Assert\Range(min: 1, max: self::MAX_PAGE)]
        public int $page = 1,
        #[Assert\Range(min: 1, max: 50)]
        public int $limit = 20,
    ) {
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}

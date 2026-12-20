<?php

namespace App\Api;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Pagination lue dans la query string (?page=2&limit=10) par #[MapQueryString].
 */
class PaginationQuery
{
    public function __construct(
        #[Assert\Positive]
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

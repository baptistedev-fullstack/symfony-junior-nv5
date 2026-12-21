<?php

namespace App\Dto;

use App\Api\PaginationQuery;
use App\Library\LoanStatus;

/**
 * Filtres de GET /api/loans : pagination et statut. Lu avec skip_invalid_attributes, comme BookFilter :
 * un statut inconnu (?status=lost) est ignoré.
 */
final class LoanFilter extends PaginationQuery
{
    public function __construct(
        int $page = 1,
        int $limit = 20,
        public ?LoanStatus $status = null,
    ) {
        parent::__construct($page, $limit);
    }
}

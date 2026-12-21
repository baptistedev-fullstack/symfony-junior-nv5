<?php

namespace App\Dto;

use App\Api\BookIdTransformer;
use App\Entity\Loan;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps de POST /api/loans : {"bookId": 3, "borrower": {"name": …, "email": …}}.
 */
#[Map(target: Loan::class)]
final class LoanInput
{
    public function __construct(
        #[Map(target: 'book', transform: BookIdTransformer::class)]
        public int $bookId,
        // Valid : les contraintes de BorrowerInput sont vérifiées, avec le chemin borrower.name ou borrower.email.
        #[Assert\Valid]
        public BorrowerInput $borrower,
    ) {
    }
}

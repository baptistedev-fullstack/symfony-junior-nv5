<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps de POST /api/loans : {"bookId": 3, "borrower": {"name": …, "email": …}}.
 * Aucun map(LoanInput → Loan) : LoanService construit l'emprunt sous verrou ; seul l'emprunteur passe par l'ObjectMapper.
 */
final class LoanInput
{
    public function __construct(
        // Pas de #[Map] : LoanController cherche le livre lui-même, avec BookFinder.
        public int $bookId,
        // Valid : les contraintes de BorrowerInput sont vérifiées, avec le chemin borrower.name ou borrower.email.
        #[Assert\Valid]
        public BorrowerInput $borrower,
    ) {
    }
}

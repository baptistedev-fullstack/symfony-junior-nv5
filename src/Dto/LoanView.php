<?php

namespace App\Dto;

use App\Entity\Loan;
use App\Library\LoanStatus;
use Symfony\Component\Clock\DatePoint;

/**
 * Un emprunt tel que l'API le rend. Les auteurs et les livres sont sérialisés depuis l'entité, avec des groupes ;
 * ici, le statut dépend de l'heure : un DTO de sortie le calcule une fois, avec l'horloge, et le sérialiseur n'a
 * plus qu'à copier des propriétés publiques.
 */
final readonly class LoanView
{
    /**
     * @param array{id: int, title: string}      $book
     * @param array{name: string, email: string} $borrower
     */
    private function __construct(
        public int $id,
        public array $book,
        public array $borrower,
        public DatePoint $borrowedAt,
        public DatePoint $dueAt,
        public ?DatePoint $returnedAt,
        public LoanStatus $status,
    ) {
    }

    public static function from(Loan $loan, DatePoint $now): self
    {
        $book = $loan->getBook();

        return new self(
            (int) $loan->getId(),
            ['id' => (int) $book->getId(), 'title' => $book->getTitle()],
            ['name' => $loan->getBorrower()->getName(), 'email' => $loan->getBorrower()->getEmail()],
            $loan->getBorrowedAt(),
            $loan->getDueAt(),
            $loan->getReturnedAt(),
            $loan->status($now),
        );
    }
}

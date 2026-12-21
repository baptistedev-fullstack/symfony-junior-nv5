<?php

namespace App\Library;

use App\Entity\Book;
use App\Entity\Borrower;
use App\Entity\Loan;
use App\Repository\BookRepository;
use App\Repository\LoanRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Emprunt et retour d'un livre. L'heure vient de l'horloge de symfony/clock.
 */
final readonly class LoanService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BookRepository $books,
        private LoanRepository $loans,
    ) {
    }

    /**
     * Deux emprunts simultanés du dernier exemplaire : le verrou sur la ligne du livre fait attendre le second
     * jusqu'à la fin de la transaction du premier ; il compte alors l'emprunt de celui-ci et reçoit NoCopyAvailable.
     * Si c'est une suppression du livre qui tenait le verrou, le livre n'existe plus : 422, comme un livre inconnu.
     *
     * @throws NoCopyAvailable
     */
    public function borrow(Book $book, Borrower $borrower): Loan
    {
        return $this->entityManager->wrapInTransaction(function () use ($book, $borrower): Loan {
            if (!$this->books->lockForWriting($book)) {
                throw new UnprocessableEntityHttpException(\sprintf('Livre %d introuvable.', $book->getId()));
            }
            if ($this->loans->countOngoingFor($book) >= $book->getCopies()) {
                throw new NoCopyAvailable();
            }

            $loan = new Loan($book, $borrower, new DatePoint());
            $this->entityManager->persist($loan);

            return $loan;
        });
    }

    public function giveBack(Loan $loan): void
    {
        $this->entityManager->wrapInTransaction(function () use ($loan): void {
            // Deux retours simultanés : le second attend, relit l'emprunt et le trouve rendu.
            $this->entityManager->refresh($loan, LockMode::PESSIMISTIC_WRITE);
            if (null !== $loan->getReturnedAt()) {
                throw new ConflictHttpException('Cet emprunt est déjà rendu.');
            }

            // Si l'horloge a reculé depuis l'emprunt, le retour reste à la date d'emprunt : jamais avant.
            $now = new DatePoint();
            $loan->markReturned($now < $loan->getBorrowedAt() ? $loan->getBorrowedAt() : $now);
        });
    }
}

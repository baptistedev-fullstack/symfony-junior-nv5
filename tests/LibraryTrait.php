<?php

namespace App\Tests;

use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Borrower;
use App\Entity\Loan;
use App\Library\Genre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\DatePoint;

/**
 * Crée et enregistre auteurs, livres et emprunts pour les tests qui lisent la base.
 */
trait LibraryTrait
{
    private function createAuthor(string $name = 'Ursula Le Guin'): Author
    {
        $author = new Author($name, 1929, new DatePoint('2026-12-01 10:00 UTC'));
        $this->entityManager()->persist($author);

        return $author;
    }

    private function createBook(Author $author, string $isbn = '9782253000013', int $copies = 2): Book
    {
        $book = new Book('Les Dépossédés', $isbn, 1974, Genre::Novel, $copies, $author, new DatePoint('2026-12-01 10:00 UTC'));
        $this->entityManager()->persist($book);

        return $book;
    }

    private function createLoan(Book $book, bool $returned = false): Loan
    {
        $loan = new Loan($book, new Borrower('Léa Martin', 'lea@example.com'), new DatePoint('2026-12-01 10:00 UTC'));
        if ($returned) {
            $loan->markReturned(new DatePoint('2026-12-05 10:00 UTC'));
        }
        $this->entityManager()->persist($loan);

        return $loan;
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}

<?php

namespace App\Tests\Library;

use App\Entity\Book;
use App\Entity\Borrower;
use App\Library\LoanService;
use App\Library\NoCopyAvailable;
use App\Tests\LibraryTrait;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class LoanServiceTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use LibraryTrait;

    // Absents des données de démonstration : les tests de concurrence écrivent pour de bon dans la base.
    private const string RACE_ISBN = '9790000000001';
    private const string RACE_AUTHOR = 'Auteur du test de concurrence';

    private LoanService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        // Une exécution interrompue (Ctrl-C) pendant un test de concurrence a pu laisser ses données : on repart propre.
        $this->removeRaceData();
        self::mockTime('2026-12-02 10:00:00 UTC');
        $this->service = static::getContainer()->get(LoanService::class);
    }

    protected function tearDown(): void
    {
        // Sous DAMA, rien à faire : tout est annulé. Après un test de concurrence, ce qu'il a validé est supprimé.
        if (self::$booted) {
            $connection = $this->connection();
            while ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $this->removeRaceData();
        }
        parent::tearDown();
    }

    /**
     * Les emprunts du livre partent avec lui (ON DELETE CASCADE) ; l'auteur, même si le livre a déjà disparu.
     * Sous DAMA, la suppression a lieu dans la transaction du test, et n'efface donc rien pour de bon.
     */
    private function removeRaceData(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM book WHERE isbn = ?', [self::RACE_ISBN]);
        $connection->executeStatement('DELETE FROM author WHERE name = ?', [self::RACE_AUTHOR]);
    }

    private function borrower(): Borrower
    {
        return new Borrower('Hugo Bernard', 'hugo@example.com');
    }

    private function connection(): Connection
    {
        return $this->entityManager()->getConnection();
    }

    private function loanCount(Book $book): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM loan WHERE book_id = ?', [$book->getId()]);
    }

    public function testBorrowSetsDatesFromTheClock(): void
    {
        $book = $this->createBook($this->createAuthor());
        $this->entityManager()->flush();

        $loan = $this->service->borrow($book, $this->borrower());

        $this->assertNotNull($loan->getId(), 'L\'emprunt est enregistré.');
        $this->assertSame('2026-12-02T10:00:00+00:00', $loan->getBorrowedAt()->format(\DATE_ATOM));
        $this->assertSame('2026-12-23T10:00:00+00:00', $loan->getDueAt()->format(\DATE_ATOM));
        $this->assertSame('Hugo Bernard', $loan->getBorrower()->getName());
    }

    public function testLastCopyCanBeBorrowedOnceOnly(): void
    {
        $book = $this->createBook($this->createAuthor(), copies: 1);
        $this->entityManager()->flush();
        $this->service->borrow($book, $this->borrower());

        try {
            $this->service->borrow($book, $this->borrower());
            $this->fail('Le second emprunt du dernier exemplaire doit être refusé.');
        } catch (NoCopyAvailable $e) {
            $this->assertSame('Aucun exemplaire disponible pour ce livre.', $e->getMessage());
        }
        $this->assertSame(1, $this->loanCount($book));
    }

    public function testReturnedLoanFreesTheCopy(): void
    {
        $book = $this->createBook($this->createAuthor(), copies: 1);
        $this->entityManager()->flush();
        $loan = $this->service->borrow($book, $this->borrower());

        self::mockTime('2026-12-05 10:00:00 UTC');
        $this->service->giveBack($loan);
        $again = $this->service->borrow($book, $this->borrower());

        $this->assertSame('2026-12-05T10:00:00+00:00', $loan->getReturnedAt()?->format(\DATE_ATOM));
        $this->assertNotSame($loan->getId(), $again->getId());
        $this->assertSame(2, $this->loanCount($book));
    }

    public function testGivingBackTwiceIs409(): void
    {
        $book = $this->createBook($this->createAuthor());
        $this->entityManager()->flush();
        $loan = $this->service->borrow($book, $this->borrower());
        $this->service->giveBack($loan);

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('Cet emprunt est déjà rendu.');

        $this->service->giveBack($loan);
    }

    public function testReturnIsNeverBeforeTheBorrowing(): void
    {
        $book = $this->createBook($this->createAuthor());
        $this->entityManager()->flush();
        $loan = $this->service->borrow($book, $this->borrower());

        // L'horloge recule (réglage NTP, autre serveur) : le retour reste à la date d'emprunt, pas avant.
        self::mockTime('2026-12-01 09:00:00 UTC');
        $this->service->giveBack($loan);

        $this->assertSame('2026-12-02T10:00:00+00:00', $loan->getReturnedAt()?->format(\DATE_ATOM));
    }

    /**
     * Hors de la transaction de DAMA (#[SkipDatabaseRollback]) : un autre processus, avec sa propre connexion,
     * doit voir le livre. Ce que le test valide est supprimé dans tearDown().
     */
    #[SkipDatabaseRollback]
    public function testConcurrentBorrowsOfTheLastCopy(): void
    {
        $book = $this->createBook($this->createAuthor(self::RACE_AUTHOR), self::RACE_ISBN, copies: 1);
        $this->entityManager()->flush();

        // Première connexion : un emprunt est en cours d'écriture, la ligne du livre est verrouillée.
        $this->holdTheBookAndInsertALoan($book);
        // Seconde connexion, dans un autre processus : un emprunt du même livre par l'API.
        $race = ConcurrentRequest::start('POST', '/api/loans', [
            'bookId' => $book->getId(),
            'borrower' => ['name' => 'Camille Durand', 'email' => 'camille@example.com'],
        ]);

        $this->assertTrue($race->waitsForALock($this->connection()), 'Le second emprunt doit attendre le verrou du livre.');
        $this->connection()->commit();
        [$status, $body] = $race->finish();

        $this->assertSame(409, $status);
        $this->assertSame('Aucun exemplaire disponible pour ce livre.', $body['detail'] ?? null);
        $this->assertSame(1, $this->loanCount($book));
    }

    /**
     * Un livre dont un emprunt s'écrit au même moment n'est pas supprimé : DELETE prend le même verrou que l'emprunt,
     * puis voit l'emprunt en cours. Sans verrou, la suppression emporterait l'emprunt (ON DELETE CASCADE).
     */
    #[SkipDatabaseRollback]
    public function testDeletingABookWaitsForAConcurrentBorrow(): void
    {
        $book = $this->createBook($this->createAuthor(self::RACE_AUTHOR), self::RACE_ISBN, copies: 1);
        $this->entityManager()->flush();

        $this->holdTheBookAndInsertALoan($book);
        $race = ConcurrentRequest::start('DELETE', '/api/books/'.$book->getId());

        $this->assertTrue($race->waitsForALock($this->connection()), 'La suppression doit attendre le verrou du livre.');
        $this->connection()->commit();
        [$status, $body] = $race->finish();

        $this->assertSame(409, $status);
        $this->assertSame('Ce livre a un emprunt en cours.', $body['detail'] ?? null);
        $this->assertSame(1, $this->loanCount($book));
    }

    /**
     * L'ordre inverse : la suppression du livre tient le verrou quand l'emprunt arrive. L'emprunt a déjà trouvé le livre
     * (BookFinder), puis attend le verrou ; après le COMMIT, la ligne n'existe plus. Il doit répondre 422, comme pour
     * un livre inconnu, et non laisser la clé étrangère de loan.book_id refuser l'INSERT en 500.
     */
    #[SkipDatabaseRollback]
    public function testBorrowingABookConcurrentlyDeletedIs422(): void
    {
        $book = $this->createBook($this->createAuthor(self::RACE_AUTHOR), self::RACE_ISBN, copies: 1);
        $this->entityManager()->flush();

        // Première connexion : ce que fait BookController::delete() dans sa transaction, arrêté avant le COMMIT.
        $connection = $this->connection();
        $connection->beginTransaction();
        $connection->fetchOne('SELECT id FROM book WHERE id = ? FOR UPDATE', [$book->getId()]);
        $connection->delete('book', ['id' => $book->getId()]);
        $race = ConcurrentRequest::start('POST', '/api/loans', [
            'bookId' => $book->getId(),
            'borrower' => ['name' => 'Camille Durand', 'email' => 'camille@example.com'],
        ]);

        $this->assertTrue($race->waitsForALock($connection), 'L\'emprunt doit attendre la suppression du livre.');
        $connection->commit();
        [$status, $body] = $race->finish();

        $this->assertSame(422, $status);
        $this->assertSame(\sprintf('Livre %d introuvable.', $book->getId()), $body['detail'] ?? null);
        $this->assertSame(0, $this->loanCount($book));
    }

    /**
     * Deux retours simultanés du même emprunt : le second attend le premier, relit l'emprunt et reçoit la 409,
     * au lieu d'écraser la date de retour.
     */
    #[SkipDatabaseRollback]
    public function testConcurrentReturnsOfTheSameLoan(): void
    {
        $book = $this->createBook($this->createAuthor(self::RACE_AUTHOR), self::RACE_ISBN);
        $loan = $this->createLoan($book);
        $this->entityManager()->flush();

        // Première connexion : un retour est en cours d'écriture, la ligne de l'emprunt est verrouillée.
        $connection = $this->connection();
        $connection->beginTransaction();
        $connection->fetchOne('SELECT id FROM loan WHERE id = ? FOR UPDATE', [$loan->getId()]);
        $connection->update('loan', ['returned_at' => '2026-12-02 10:00:00'], ['id' => $loan->getId()]);
        $race = ConcurrentRequest::start('POST', '/api/loans/'.$loan->getId().'/return');

        $this->assertTrue($race->waitsForALock($connection), 'Le second retour doit attendre le verrou de l\'emprunt.');
        $connection->commit();
        [$status, $body] = $race->finish();

        $this->assertSame(409, $status);
        $this->assertSame('Cet emprunt est déjà rendu.', $body['detail'] ?? null);
        $this->assertSame('2026-12-02 10:00:00', $connection->fetchOne('SELECT returned_at FROM loan WHERE id = ?', [$loan->getId()]));
    }

    /**
     * Ce que fait LoanService::borrow() dans sa transaction, arrêté avant le COMMIT.
     */
    private function holdTheBookAndInsertALoan(Book $book): void
    {
        $connection = $this->connection();
        $connection->beginTransaction();
        $connection->fetchOne('SELECT id FROM book WHERE id = ? FOR UPDATE', [$book->getId()]);
        $connection->insert('loan', [
            'book_id' => $book->getId(),
            'borrower_name' => 'Hugo Bernard',
            'borrower_email' => 'hugo@example.com',
            'borrowed_at' => '2026-12-02 10:00:00',
            'due_at' => '2026-12-23 10:00:00',
        ]);
    }
}

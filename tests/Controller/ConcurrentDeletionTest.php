<?php

namespace App\Tests\Controller;

use App\Entity\Author;
use App\Tests\Library\ConcurrentRequest;
use App\Tests\LibraryTrait;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Un auteur supprimé pendant qu'un livre s'écrit pour lui : le contrôle du contrôleur ne voit pas l'autre requête,
 * c'est la clé étrangère de book.author_id qui refuse. Elle doit donner la même réponse que le contrôle, jamais une 500.
 *
 * Comme dans LoanServiceTest, le premier participant est simulé en SQL dans la connexion du test, arrêté avant
 * le COMMIT ; le second passe par l'API dans un autre processus, et attend le verrou que PostgreSQL pose pour la clé.
 * Ces tests écrivent pour de bon dans la base (#[SkipDatabaseRollback]) : tearDown() supprime ce qu'ils ont validé.
 */
final class ConcurrentDeletionTest extends KernelTestCase
{
    use LibraryTrait;

    // Absents des données de démonstration et des autres tests de concurrence.
    private const string RACE_ISBN = '9790000000025';
    private const string RACE_AUTHOR = 'Auteur du test de suppression';
    private const string OTHER_RACE_AUTHOR = 'Autre auteur du test de suppression';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->removeRaceData();
    }

    protected function tearDown(): void
    {
        if (self::$booted) {
            $connection = $this->connection();
            while ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $this->removeRaceData();
        }
        parent::tearDown();
    }

    private function removeRaceData(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM book WHERE isbn = ?', [self::RACE_ISBN]);
        $connection->executeStatement('DELETE FROM author WHERE name IN (?, ?)', [self::RACE_AUTHOR, self::OTHER_RACE_AUTHOR]);
    }

    private function connection(): Connection
    {
        return $this->entityManager()->getConnection();
    }

    /**
     * @return array<string, mixed>
     */
    private function bookBody(Author $author): array
    {
        return ['title' => 'Course', 'isbn' => self::RACE_ISBN, 'year' => 2001, 'genre' => 'novel', 'copies' => 1, 'authorId' => $author->getId()];
    }

    /**
     * Un livre s'écrit pour l'auteur, pas encore validé : le DELETE concurrent compte zéro livre, puis sa suppression
     * attend le verrou de la clé étrangère. Après le COMMIT, la base la refuse : 409, comme le contrôle.
     */
    #[SkipDatabaseRollback]
    public function testDeletingAnAuthorWhileABookIsWrittenForHimIs409(): void
    {
        $author = $this->createAuthor(self::RACE_AUTHOR);
        $this->entityManager()->flush();

        $connection = $this->connection();
        $connection->beginTransaction();
        $connection->insert('book', [
            'created_at' => '2026-12-02 10:00:00',
            'title' => 'Course',
            'isbn' => self::RACE_ISBN,
            'year' => 2001,
            'genre' => 'novel',
            'copies' => 1,
            'author_id' => $author->getId(),
        ]);
        $race = ConcurrentRequest::start('DELETE', '/api/authors/'.$author->getId());

        $this->assertTrue($race->waitsForALock($connection), 'La suppression doit attendre le livre en cours d\'écriture.');
        $connection->commit();
        [$status, $body] = $race->finish();

        $this->assertSame(409, $status);
        $this->assertSame('Cet auteur a encore des livres : supprimez-les d\'abord.', $body['detail'] ?? null);
        $this->assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM author WHERE id = ?', [$author->getId()]));
    }

    /**
     * L'auteur est en cours de suppression : le POST concurrent le trouve encore, puis son INSERT attend le verrou
     * de la clé étrangère. Après le COMMIT, l'auteur n'existe plus : 422, comme pour un auteur inconnu.
     */
    #[SkipDatabaseRollback]
    public function testCreatingABookForAnAuthorBeingDeletedIs422(): void
    {
        $author = $this->createAuthor(self::RACE_AUTHOR);
        $this->entityManager()->flush();

        $this->holdTheDeletionOf($author);
        $race = ConcurrentRequest::start('POST', '/api/books', $this->bookBody($author));

        $this->assertTrue($race->waitsForALock($this->connection()), 'La création doit attendre la suppression de l\'auteur.');
        $this->connection()->commit();
        [$status, $body] = $race->finish();

        $this->assertSame(422, $status);
        $this->assertSame(\sprintf('Auteur %d introuvable.', $author->getId()), $body['detail'] ?? null);
        $this->assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM book WHERE isbn = ?', [self::RACE_ISBN]));
    }

    /**
     * Même course pour un PUT qui change l'auteur du livre.
     */
    #[SkipDatabaseRollback]
    public function testMovingABookToAnAuthorBeingDeletedIs422(): void
    {
        $book = $this->createBook($this->createAuthor(self::RACE_AUTHOR), self::RACE_ISBN);
        $other = $this->createAuthor(self::OTHER_RACE_AUTHOR);
        $this->entityManager()->flush();

        $this->holdTheDeletionOf($other);
        $race = ConcurrentRequest::start('PUT', '/api/books/'.$book->getId(), $this->bookBody($other));

        $this->assertTrue($race->waitsForALock($this->connection()), 'Le remplacement doit attendre la suppression de l\'auteur.');
        $this->connection()->commit();
        [$status, $body] = $race->finish();

        $this->assertSame(422, $status);
        $this->assertSame(\sprintf('Auteur %d introuvable.', $other->getId()), $body['detail'] ?? null);
        $this->assertSame(
            ['title' => 'Les Dépossédés', 'author_id' => $book->getAuthor()->getId()],
            $this->connection()->fetchAssociative('SELECT title, author_id FROM book WHERE id = ?', [$book->getId()]),
            'Le livre n\'a pas changé.',
        );
    }

    /**
     * Ce que fait AuthorController::delete() dans sa transaction, arrêté avant le COMMIT.
     */
    private function holdTheDeletionOf(Author $author): void
    {
        $connection = $this->connection();
        $connection->beginTransaction();
        $connection->delete('author', ['id' => $author->getId()]);
    }
}

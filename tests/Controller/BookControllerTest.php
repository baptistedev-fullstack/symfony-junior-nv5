<?php

namespace App\Tests\Controller;

use App\Entity\Book;
use App\Entity\Loan;
use App\Repository\BookRepository;
use App\Tests\Api\ApiTestCase;

final class BookControllerTest extends ApiTestCase
{
    private const array NEW_BOOK = [
        'title' => 'Vers de poche',
        'isbn' => '9780000000019',
        'year' => 1999,
        'genre' => 'poetry',
        'copies' => 3,
    ];

    /**
     * @return array<string, mixed>
     */
    private function newBook(string $authorName = 'Paul Claudel'): array
    {
        return self::NEW_BOOK + ['authorId' => $this->authorId($authorName)];
    }

    private function bookId(string $title): int
    {
        $book = $this->entityManager()->getRepository(Book::class)->findOneBy(['title' => $title]);
        self::assertNotNull($book, \sprintf('Livre « %s » absent des données de démonstration.', $title));

        return (int) $book->getId();
    }

    public function testListShowsBookWithAuthorSummary(): void
    {
        $this->request('GET', '/api/books?limit=1');

        $this->assertResponseIsSuccessful();
        $body = $this->json();
        $this->assertSame([1, 1, 10], [$body['page'], $body['limit'], $body['total']]);
        $book = $body['items'][0];
        $this->assertEqualsCanonicalizing(['id', 'title', 'isbn', 'year', 'genre', 'copies', 'author', 'createdAt'], array_keys($book));
        $this->assertSame(['Les Dépossédés', '9782253000013', 1974, 'novel', 2], [$book['title'], $book['isbn'], $book['year'], $book['genre'], $book['copies']]);
        $this->assertSame(['id' => $this->authorId('Ursula Le Guin'), 'name' => 'Ursula Le Guin'], $book['author']);
        $this->assertSame('10', $this->client->getResponse()->headers->get('X-Total-Count'));
        $this->assertMatchesContract('/api/books', 'get');
    }

    public function testFiltersCombine(): void
    {
        $authorId = $this->authorId('Ursula Le Guin');

        $this->request('GET', '/api/books?genre=novel&authorId='.$authorId);

        $this->assertResponseIsSuccessful();
        $body = $this->json();
        $this->assertSame(['Les Dépossédés', 'La Main gauche de la nuit'], array_column($body['items'], 'title'));
        $this->assertSame(2, $body['total']);
        $this->assertStringContainsString('genre=novel', (string) $this->client->getResponse()->headers->get('Link'));
        $this->assertMatchesContract('/api/books', 'get');
    }

    public function testYearFilter(): void
    {
        $this->request('GET', '/api/books?year=2008');

        $this->assertSame(['Les Années'], array_column($this->json()['items'], 'title'));
        $this->assertMatchesContract('/api/books', 'get');
    }

    public function testInvalidFiltersAreIgnored(): void
    {
        $this->request('GET', '/api/books?genre=manga&year=abc');

        $this->assertResponseIsSuccessful();
        $this->assertSame(10, $this->json()['total']);
        $this->assertMatchesContract('/api/books', 'get');
    }

    public function testLimitThatIsNotANumberIsIgnored(): void
    {
        // Comme les filtres : une limite inutilisable est ignorée (20 par défaut) ; une limite hors bornes est une 400.
        $this->request('GET', '/api/books?limit=abc&page=abc');

        $this->assertResponseIsSuccessful();
        $this->assertSame([1, 20, 10], [$this->json()['page'], $this->json()['limit'], $this->json()['total']]);
        $this->assertMatchesContract('/api/books', 'get');
    }

    public function testLimitOutOfRangeIsStill400(): void
    {
        $this->request('GET', '/api/books?limit=500&genre=manga');

        $this->assertProblem(400);
        $this->assertSame(['limit' => 'Cette valeur doit être comprise entre 1 et 50.'], $this->violations());
        $this->assertMatchesContract('/api/books', 'get');
    }

    public function testHugePageIs400NotAServerError(): void
    {
        $this->request('GET', '/api/books?page=461168601842738792&limit=20');

        $this->assertProblem(400);
        $this->assertSame(['page' => 'Cette valeur doit être comprise entre 1 et 1000000.'], $this->violations());
        $this->assertMatchesContract('/api/books', 'get');
    }

    public function testCreateMapsEnumAndAuthor(): void
    {
        $this->request('POST', '/api/books', $this->newBook(), auth: true);

        $this->assertResponseStatusCodeSame(201);
        $body = $this->json();
        $this->assertSame('/api/books/'.$body['id'], $this->client->getResponse()->headers->get('Location'));
        $this->assertSame('poetry', $body['genre']);
        $this->assertSame(['id' => $this->authorId('Paul Claudel'), 'name' => 'Paul Claudel'], $body['author']);
        $this->assertSame(['Vers de poche', '9780000000019', 1999, 3], [$body['title'], $body['isbn'], $body['year'], $body['copies']]);
        $this->assertMatchesContract('/api/books', 'post');

        $this->entityManager()->clear();
        $book = $this->entityManager()->find(Book::class, $body['id']);
        $this->assertNotNull($book);
        $this->assertSame('Paul Claudel', $book->getAuthor()->getName());
    }

    public function testDatesAreUtcIso8601(): void
    {
        $this->request('POST', '/api/books', $this->newBook(), auth: true);

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $this->json()['createdAt']);
        $this->request('GET', '/api/books?limit=1');
        $this->assertSame('2026-12-01T10:00:00+00:00', $this->json()['items'][0]['createdAt']);
    }

    public function testCreateValidatesInFrench(): void
    {
        $body = ['title' => '', 'isbn' => '123', 'year' => 1000, 'copies' => 0] + $this->newBook();
        $this->request('POST', '/api/books', $body, auth: true);

        $this->assertProblem(422);
        $this->assertSame([
            'copies' => 'Cette valeur doit être comprise entre 1 et 20.',
            'isbn' => 'L\'ISBN doit comporter 13 chiffres, sans tiret.',
            'title' => 'Cette valeur ne doit pas être vide.',
            'year' => \sprintf('Cette valeur doit être comprise entre 1450 et %d.', (int) date('Y') + 1),
        ], $this->violations());
        $this->assertMatchesContract('/api/books', 'post');
    }

    public function testTitleOfSpacesOnlyIs422(): void
    {
        $this->request('POST', '/api/books', ['title' => '   '] + $this->newBook(), auth: true);

        $this->assertProblem(422);
        $this->assertSame(['title' => 'Cette valeur ne doit pas être vide.'], $this->violations());
    }

    public function testIsbnWithHyphensIs422(): void
    {
        $this->request('POST', '/api/books', ['isbn' => '978-0-00-000001-9'] + $this->newBook(), auth: true);

        $this->assertProblem(422);
        $this->assertSame(['isbn' => 'L\'ISBN doit comporter 13 chiffres, sans tiret.'], $this->violations());
    }

    public function testIsbnWithBadChecksumIs422(): void
    {
        $this->request('POST', '/api/books', ['isbn' => '9780000000011'] + $this->newBook(), auth: true);

        $this->assertProblem(422);
        $this->assertSame(['isbn' => 'Cette valeur n\'est pas un code ISBN-13 valide.'], $this->violations());
    }

    public function testUnknownGenreIs422(): void
    {
        $this->request('POST', '/api/books', ['genre' => 'manga'] + $this->newBook(), auth: true);

        $this->assertProblem(422);
        $this->assertSame(['genre'], array_keys($this->violations()));
        $this->assertMatchesContract('/api/books', 'post');
    }

    public function testUnknownAuthorIs422(): void
    {
        $this->request('POST', '/api/books', ['authorId' => 999] + $this->newBook(), auth: true);

        $this->assertProblem(422, 'Auteur 999 introuvable.');
        $this->assertMatchesContract('/api/books', 'post');
    }

    public function testDuplicateIsbnIs409(): void
    {
        $this->request('POST', '/api/books', ['isbn' => '9782253000013'] + $this->newBook(), auth: true);

        $this->assertProblem(409, 'Un livre a déjà cet ISBN.');
        $this->assertMatchesContract('/api/books', 'post');
        $this->entityManager()->clear();
        $this->assertCount(10, $this->entityManager()->getRepository(Book::class)->findAll());
    }

    public function testRaceOnIsbnIs409NotAServerError(): void
    {
        // Le contrôle préalable ne voit pas le doublon (une autre requête vient de l'insérer) : la contrainte d'unicité tranche.
        $blind = new class(static::getContainer()->get('doctrine')) extends BookRepository {
            public function findOneByIsbn(string $isbn): ?Book
            {
                return null;
            }
        };
        static::getContainer()->set(BookRepository::class, $blind);

        $this->request('POST', '/api/books', ['isbn' => '9782253000013'] + $this->newBook(), auth: true);

        $this->assertProblem(409, 'Un livre a déjà cet ISBN.');
        $this->assertMatchesContract('/api/books', 'post');
    }

    public function testShowAndUnknownBook(): void
    {
        $id = $this->bookId('La Place');

        $this->request('GET', '/api/books/'.$id);
        $this->assertResponseIsSuccessful();
        $this->assertSame('La Place', $this->json()['title']);
        $this->assertMatchesContract('/api/books/{id}', 'get');

        $this->request('GET', '/api/books/999999');
        $this->assertProblem(404, 'Livre introuvable.');
        $this->assertMatchesContract('/api/books/{id}', 'get');
    }

    public function testIdWithLeadingZeroIs404(): void
    {
        // Seule la forme canonique d'un identifiant est acceptée : /api/books/012 ne désigne pas le livre 12.
        $id = $this->bookId('La Place');

        $this->request('GET', '/api/books/0'.$id);

        $this->assertProblem(404, 'Livre introuvable.');
        $this->assertMatchesContract('/api/books/{id}', 'get');
    }

    public function testReplaceUpdatesTheSameBook(): void
    {
        $id = $this->bookId('La Place');

        $this->request('PUT', '/api/books/'.$id, $this->newBook('Marjane Satrapi'), auth: true);

        $this->assertResponseIsSuccessful();
        $body = $this->json();
        $this->assertSame([$id, 'Vers de poche', 'poetry', 3], [$body['id'], $body['title'], $body['genre'], $body['copies']]);
        $this->assertSame('Marjane Satrapi', $body['author']['name']);
        $this->assertMatchesContract('/api/books/{id}', 'put');

        $this->entityManager()->clear();
        $book = $this->entityManager()->find(Book::class, $id);
        $this->assertNotNull($book);
        $this->assertSame(['Vers de poche', '9780000000019', 'Marjane Satrapi'], [$book->getTitle(), $book->getIsbn(), $book->getAuthor()->getName()]);
        $this->assertCount(10, $this->entityManager()->getRepository(Book::class)->findAll());
    }

    public function testReplaceKeepingItsOwnIsbnIsAllowed(): void
    {
        $id = $this->bookId('La Place');

        $this->request('PUT', '/api/books/'.$id, ['isbn' => '9782070360024', 'copies' => 5] + $this->newBook(), auth: true);

        $this->assertResponseIsSuccessful();
        $this->assertSame(5, $this->json()['copies']);
    }

    public function testReplaceWithAnotherBooksIsbnIs409(): void
    {
        $id = $this->bookId('La Place');

        $this->request('PUT', '/api/books/'.$id, ['isbn' => '9782253000013'] + $this->newBook(), auth: true);

        $this->assertProblem(409, 'Un livre a déjà cet ISBN.');
        $this->assertMatchesContract('/api/books/{id}', 'put');
    }

    public function testReplaceUnknownBookIs404(): void
    {
        $this->request('PUT', '/api/books/999999', $this->newBook(), auth: true);

        $this->assertProblem(404, 'Livre introuvable.');
        $this->assertMatchesContract('/api/books/{id}', 'put');
    }

    public function testDeleteBookWithOngoingLoanIs409(): void
    {
        $id = $this->bookId('Les Années');

        $this->request('DELETE', '/api/books/'.$id, auth: true);

        $this->assertProblem(409, 'Ce livre a un emprunt en cours.');
        $this->assertMatchesContract('/api/books/{id}', 'delete');
        $this->entityManager()->clear();
        $this->assertNotNull($this->entityManager()->find(Book::class, $id));
    }

    public function testDeleteBookWithOnlyReturnedLoansIs204(): void
    {
        $id = $this->bookId('Les Dépossédés');
        $this->assertCount(3, $this->entityManager()->getRepository(Loan::class)->findAll());

        $this->request('DELETE', '/api/books/'.$id, auth: true);

        $this->assertResponseStatusCodeSame(204);
        $this->assertMatchesContract('/api/books/{id}', 'delete');
        $this->entityManager()->clear();
        $this->assertNull($this->entityManager()->find(Book::class, $id));
        $this->assertCount(2, $this->entityManager()->getRepository(Loan::class)->findAll());
    }

    public function testDeleteUnknownBookIs404(): void
    {
        $this->request('DELETE', '/api/books/999999', auth: true);

        $this->assertProblem(404, 'Livre introuvable.');
        $this->assertMatchesContract('/api/books/{id}', 'delete');
    }

    public function testWritesNeedTheToken(): void
    {
        $this->request('POST', '/api/books', $this->newBook());

        $this->assertProblem(401);
    }

    public function testBodyThatIsNotAnObjectIsA422InFrench(): void
    {
        $this->assertNonObjectBodiesAre422('/api/books');
    }
}

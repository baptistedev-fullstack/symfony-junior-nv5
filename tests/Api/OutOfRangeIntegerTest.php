<?php

namespace App\Tests\Api;

use App\Entity\Book;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Les identifiants et les années sont des colonnes integer (int4 sous PostgreSQL, au plus 2147483647).
 * Un entier plus grand, accepté par PHP, ne doit jamais atteindre la base : PostgreSQL répondrait
 * « out of range for type integer », soit une 500. Il donne une 404, une 400 ou une 422, ou il est ignoré.
 */
final class OutOfRangeIntegerTest extends ApiTestCase
{
    private const string TOO_BIG = '2147483648';
    private const string HUGE = '99999999999999999999';

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function unknownIds(): iterable
    {
        // La borne elle-même atteint la base, qui ne trouve rien.
        yield 'GET livre 2147483647' => ['GET', '/api/books/2147483647', 'Livre introuvable.'];
        foreach ([self::TOO_BIG, self::HUGE] as $id) {
            yield 'GET auteur '.$id => ['GET', '/api/authors/'.$id, 'Auteur introuvable.'];
            yield 'PUT auteur '.$id => ['PUT', '/api/authors/'.$id, 'Auteur introuvable.'];
            yield 'DELETE auteur '.$id => ['DELETE', '/api/authors/'.$id, 'Auteur introuvable.'];
            yield 'GET livre '.$id => ['GET', '/api/books/'.$id, 'Livre introuvable.'];
            yield 'PUT livre '.$id => ['PUT', '/api/books/'.$id, 'Livre introuvable.'];
            yield 'DELETE livre '.$id => ['DELETE', '/api/books/'.$id, 'Livre introuvable.'];
            yield 'GET emprunt '.$id => ['GET', '/api/loans/'.$id, 'Emprunt introuvable.'];
            yield 'POST retour '.$id => ['POST', '/api/loans/'.$id.'/return', 'Emprunt introuvable.'];
        }
    }

    #[DataProvider('unknownIds')]
    public function testIdBeyondTheColumnIs404(string $method, string $path, string $detail): void
    {
        $body = 'PUT' === $method ? ['name' => 'Colette'] : null;

        // Seules les lectures d'auteurs et de livres sont publiques.
        $this->request($method, $path, $body, auth: 'GET' !== $method || str_starts_with($path, '/api/loans'));

        $this->assertProblem(404, $detail);
    }

    public function testBookFiltersBeyondTheColumnAre400(): void
    {
        $this->request('GET', '/api/books?authorId='.self::TOO_BIG.'&year=-'.self::TOO_BIG.'1');

        $this->assertProblem(400);
        $this->assertSame([
            'authorId' => 'Cette valeur doit être comprise entre -2147483648 et 2147483647.',
            'year' => 'Cette valeur doit être comprise entre -2147483648 et 2147483647.',
        ], $this->violations());
        $this->assertMatchesContract('/api/books', 'get');
    }

    /** Plus grand qu'un entier PHP : pour le Serializer, ce n'est pas un entier (Symfony 8.2.3). Il est donc traité comme « abc ». */
    public function testNumberBeyondPhpIntegersIsNotAnInteger(): void
    {
        $this->request('GET', '/api/books');
        $unfiltered = $this->client->getResponse()->getContent();
        $this->request('GET', '/api/books?authorId='.self::HUGE);
        $this->assertResponseIsSuccessful();
        self::assertSame($unfiltered, $this->client->getResponse()->getContent());

        $this->request('GET', '/api/loans?page='.self::HUGE, auth: true);
        $this->assertResponseIsSuccessful();
        $this->assertMatchesContract('/api/loans', 'get');

        // Sans skip_invalid_attributes, il est refusé.
        $this->request('GET', '/api/authors?page='.self::HUGE);
        $this->assertProblem(400);
        $this->assertSame(['page'], array_keys($this->violations()));
        $this->assertMatchesContract('/api/authors', 'get');
    }

    public function testBookIdBeyondTheColumnInABodyIs422(): void
    {
        $this->request('POST', '/api/books', [
            'title' => 'Vers de poche',
            'isbn' => '9780000000019',
            'year' => 1999,
            'genre' => 'poetry',
            'copies' => 3,
            'authorId' => (int) self::TOO_BIG,
        ], auth: true);

        $this->assertProblem(422, 'Auteur 2147483648 introuvable.');
        $this->assertMatchesContract('/api/books', 'post');
    }

    public function testAuthorIdBeyondTheColumnInAReplaceIs422(): void
    {
        // Le PUT passe par le #[Map(transform: AuthorIdTransformer::class)] de BookInput, pas par un appel du contrôleur.
        $book = $this->entityManager()->getRepository(Book::class)->findOneBy(['title' => 'La Place']);
        self::assertNotNull($book);

        $this->request('PUT', '/api/books/'.$book->getId(), [
            'title' => 'Vers de poche',
            'isbn' => '9780000000019',
            'year' => 1999,
            'genre' => 'poetry',
            'copies' => 3,
            'authorId' => (int) self::TOO_BIG,
        ], auth: true);

        $this->assertProblem(422, 'Auteur 2147483648 introuvable.');
        $this->assertMatchesContract('/api/books/{id}', 'put');
    }

    public function testLoanBookIdBeyondTheColumnIs422(): void
    {
        $this->request('POST', '/api/loans', [
            'bookId' => (int) self::TOO_BIG,
            'borrower' => ['name' => 'Léa Martin', 'email' => 'lea@example.com'],
        ], auth: true);

        $this->assertProblem(422, 'Livre 2147483648 introuvable.');
        $this->assertMatchesContract('/api/loans', 'post');
    }
}

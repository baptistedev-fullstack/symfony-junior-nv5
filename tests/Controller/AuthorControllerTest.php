<?php

namespace App\Tests\Controller;

use App\Entity\Author;
use App\Tests\Api\ApiTestCase;

final class AuthorControllerTest extends ApiTestCase
{
    public function testListIsPaginatedWithLinkHeaders(): void
    {
        $this->request('GET', '/api/authors?limit=2');

        $this->assertResponseIsSuccessful();
        $body = $this->json();
        $this->assertCount(2, $body['items']);
        $this->assertSame(['Ursula Le Guin', 'Annie Ernaux'], array_column($body['items'], 'name'));
        $this->assertSame(1, $body['page']);
        $this->assertSame(2, $body['limit']);
        $this->assertSame(4, $body['total']);
        $headers = $this->client->getResponse()->headers;
        $this->assertSame('4', $headers->get('X-Total-Count'));
        $this->assertSame(
            '<http://localhost/api/authors?page=1&limit=2>; rel="first", '
            .'<http://localhost/api/authors?page=2&limit=2>; rel="next", '
            .'<http://localhost/api/authors?page=2&limit=2>; rel="last"',
            $headers->get('Link'),
        );
        $this->assertMatchesContract('/api/authors', 'get');
    }

    public function testSecondPageHasAPreviousLink(): void
    {
        $this->request('GET', '/api/authors?page=2&limit=3');

        $this->assertSame(['Marjane Satrapi'], array_column($this->json()['items'], 'name'));
        $this->assertSame(
            '<http://localhost/api/authors?page=1&limit=3>; rel="first", '
            .'<http://localhost/api/authors?page=1&limit=3>; rel="prev", '
            .'<http://localhost/api/authors?page=2&limit=3>; rel="last"',
            $this->client->getResponse()->headers->get('Link'),
        );
        $this->assertMatchesContract('/api/authors', 'get');
    }

    public function testDefaultPageAndLimit(): void
    {
        $this->request('GET', '/api/authors');

        $body = $this->json();
        $this->assertSame([1, 20, 4], [$body['page'], $body['limit'], $body['total']]);
        $this->assertEqualsCanonicalizing(['id', 'name', 'birthYear', 'createdAt'], array_keys($body['items'][0]));
        $this->assertSame('2026-12-01T10:00:00+00:00', $body['items'][0]['createdAt']);
        $this->assertMatchesContract('/api/authors', 'get');
    }

    public function testPageBeyondTheLastIsEmpty(): void
    {
        $this->request('GET', '/api/authors?page=9');

        $this->assertResponseIsSuccessful();
        $body = $this->json();
        $this->assertSame([], $body['items']);
        $this->assertSame(4, $body['total']);
        $this->assertMatchesContract('/api/authors', 'get');
    }

    public function testLimitOutOfRangeIs400(): void
    {
        $this->request('GET', '/api/authors?limit=500');

        $this->assertProblem(400);
        $this->assertSame(['limit' => 'Cette valeur doit être comprise entre 1 et 50.'], $this->violations());
        $this->assertMatchesContract('/api/authors', 'get');
    }

    public function testPageThatIsNotANumberIs400(): void
    {
        $this->request('GET', '/api/authors?page=abc');

        $this->assertProblem(400);
        $this->assertSame(['page' => 'Cette valeur doit être de type int.'], $this->violations());
        $this->assertMatchesContract('/api/authors', 'get');
    }

    public function testHugePageIs400NotAServerError(): void
    {
        $this->request('GET', '/api/authors?page=461168601842738792&limit=20');

        $this->assertProblem(400);
        $this->assertSame(['page' => 'Cette valeur doit être comprise entre 1 et 1000000.'], $this->violations());
        $this->assertMatchesContract('/api/authors', 'get');
    }

    public function testBodyThatIsNotAnObjectIsA422InFrench(): void
    {
        foreach (['"abc"', 'null', '[1]', '42'] as $raw) {
            $this->client->request('POST', '/api/authors', server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.self::writeToken(),
            ], content: $raw);

            $this->assertLessThan(500, $this->client->getResponse()->getStatusCode(), $raw);
            $this->assertProblem(422);
            foreach ($this->violations() as $message) {
                $this->assertStringNotContainsString('This ', $message, $raw);
            }
            $this->assertMatchesContract('/api/authors', 'post');
        }
    }

    public function testCreateReturns201WithLocation(): void
    {
        $this->request('POST', '/api/authors', ['name' => 'Colette', 'birthYear' => 1873], auth: true);

        $this->assertResponseStatusCodeSame(201);
        $body = $this->json();
        $this->assertSame('/api/authors/'.$body['id'], $this->client->getResponse()->headers->get('Location'));
        $this->assertSame(['Colette', 1873], [$body['name'], $body['birthYear']]);
        $this->assertStringEndsWith('+00:00', $body['createdAt']);
        $this->assertMatchesContract('/api/authors', 'post');

        $this->entityManager()->clear();
        $author = $this->entityManager()->find(Author::class, $body['id']);
        $this->assertNotNull($author);
        $this->assertSame('Colette', $author->getName());
    }

    public function testCreateWithoutBirthYear(): void
    {
        $this->request('POST', '/api/authors', ['name' => 'Homère'], auth: true);

        $this->assertResponseStatusCodeSame(201);
        $this->assertNull($this->json()['birthYear']);
        $this->assertMatchesContract('/api/authors', 'post');
    }

    public function testCreateValidatesInFrench(): void
    {
        $this->request('POST', '/api/authors', ['name' => '', 'birthYear' => 3000], auth: true);

        $this->assertProblem(422);
        $currentYear = (int) date('Y');
        $this->assertSame([
            'birthYear' => \sprintf('Cette valeur doit être comprise entre -3000 et %d.', $currentYear),
            'name' => 'Cette valeur ne doit pas être vide.',
        ], $this->violations());
        $this->assertMatchesContract('/api/authors', 'post');
    }

    public function testShowIncludesBookSummaries(): void
    {
        $id = $this->authorId('Annie Ernaux');

        $this->request('GET', '/api/authors/'.$id);

        $this->assertResponseIsSuccessful();
        $body = $this->json();
        $this->assertEqualsCanonicalizing(['id', 'name', 'birthYear', 'createdAt', 'books'], array_keys($body));
        $this->assertSame([$id, 'Annie Ernaux', 1940], [$body['id'], $body['name'], $body['birthYear']]);
        $this->assertSame(
            [['title' => 'Les Années', 'year' => 2008], ['title' => 'La Place', 'year' => 1983]],
            array_map(static fn (array $book): array => ['title' => $book['title'], 'year' => $book['year']], $body['books']),
        );
        $this->assertEqualsCanonicalizing(['id', 'title', 'year'], array_keys($body['books'][0]));
        $this->assertMatchesContract('/api/authors/{id}', 'get');
    }

    public function testUnknownAuthorIs404(): void
    {
        $this->request('GET', '/api/authors/999999');

        $this->assertProblem(404, 'Auteur introuvable.');
        $this->assertMatchesContract('/api/authors/{id}', 'get');
    }

    public function testReplaceKeepsTheSameId(): void
    {
        $id = $this->authorId('Paul Claudel');

        $this->request('PUT', '/api/authors/'.$id, ['name' => 'Camille Claudel', 'birthYear' => 1864], auth: true);

        $this->assertResponseIsSuccessful();
        $body = $this->json();
        $this->assertSame([$id, 'Camille Claudel', 1864], [$body['id'], $body['name'], $body['birthYear']]);
        $this->assertMatchesContract('/api/authors/{id}', 'put');

        $this->entityManager()->clear();
        $author = $this->entityManager()->find(Author::class, $id);
        $this->assertNotNull($author);
        $this->assertSame('Camille Claudel', $author->getName());
        $this->assertCount(2, $author->getBooks());
    }

    public function testReplaceUnknownAuthorIs404(): void
    {
        $this->request('PUT', '/api/authors/999999', ['name' => 'Personne'], auth: true);

        $this->assertProblem(404, 'Auteur introuvable.');
        $this->assertMatchesContract('/api/authors/{id}', 'put');
    }

    public function testDeleteAuthorWithBooksIs409(): void
    {
        $id = $this->authorId('Ursula Le Guin');

        $this->request('DELETE', '/api/authors/'.$id, auth: true);

        $this->assertProblem(409, 'Cet auteur a encore des livres : supprimez-les d\'abord.');
        $this->assertMatchesContract('/api/authors/{id}', 'delete');
        $this->entityManager()->clear();
        $this->assertNotNull($this->entityManager()->find(Author::class, $id));
    }

    public function testDeleteAuthorWithoutBooksIs204(): void
    {
        $this->request('POST', '/api/authors', ['name' => 'Colette'], auth: true);
        $id = $this->json()['id'];

        $this->request('DELETE', '/api/authors/'.$id, auth: true);

        $this->assertResponseStatusCodeSame(204);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertMatchesContract('/api/authors/{id}', 'delete');
        $this->entityManager()->clear();
        $this->assertNull($this->entityManager()->find(Author::class, $id));
    }

    public function testDeleteUnknownAuthorIs404(): void
    {
        $this->request('DELETE', '/api/authors/999999', auth: true);

        $this->assertProblem(404, 'Auteur introuvable.');
        $this->assertMatchesContract('/api/authors/{id}', 'delete');
    }
}

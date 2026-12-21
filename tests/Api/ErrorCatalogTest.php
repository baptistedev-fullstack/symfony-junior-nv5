<?php

namespace App\Tests\Api;

use App\Entity\Book;
use App\Entity\Loan;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;

/**
 * Le catalogue des erreurs : pour chaque opération et chaque code d'erreur documenté dans docs/openapi.yaml,
 * une requête réelle qui le produit, avec son corps problème exact et sa conformité au contrat.
 *
 * Dans les chemins et les corps, {author}, {book}, {lentBook} et {returnedLoan} désignent des données de démonstration :
 * Ursula Le Guin (qui a des livres), « La Place » (sans emprunt), « Le Soulier de satin » (son seul exemplaire est
 * emprunté) et l'emprunt rendu de Léa Martin. Leurs identifiants changent d'un test à l'autre.
 */
final class ErrorCatalogTest extends ApiTestCase
{
    private const string BAD_TOKEN = 'mauvais-jeton';
    private const string MALFORMED = '{"title":';
    private const string TEXT = 'du texte';
    private const string TOKEN_MISSING = 'Jeton d\'accès requis.';
    private const string TOKEN_INVALID = 'Jeton d\'accès invalide.';
    private const string LIMIT = 'limit: Cette valeur doit être comprise entre 1 et 50.';

    private const array AUTHOR = ['name' => 'Colette', 'birthYear' => 1873];
    private const array BOOK = ['title' => 'Vers de poche', 'isbn' => '9780000000019', 'year' => 1999, 'genre' => 'poetry', 'copies' => 3, 'authorId' => '{author}'];
    private const array LOAN = ['bookId' => '{book}', 'borrower' => ['name' => 'Inès Moreau', 'email' => 'ines@example.com']];

    /**
     * Méthode, chemin, corps (tableau envoyé en JSON, ou texte brut), jeton (true : le bon, false : aucun, ou ce texte),
     * statut et detail attendus, Content-Type du corps.
     *
     * @return iterable<string, array{string, string, array<mixed>|string|null, bool|string, int, string, 6?: string}>
     */
    public static function documentedErrors(): iterable
    {
        // Auteurs
        yield 'GET /api/authors 400' => ['GET', '/api/authors?limit=500', null, false, 400, self::LIMIT];
        yield 'GET /api/authors 401' => ['GET', '/api/authors', null, self::BAD_TOKEN, 401, self::TOKEN_INVALID];
        yield 'POST /api/authors 400' => ['POST', '/api/authors', self::MALFORMED, true, 400, 'Requête invalide.'];
        yield 'POST /api/authors 401' => ['POST', '/api/authors', self::AUTHOR, false, 401, self::TOKEN_MISSING];
        yield 'POST /api/authors 415' => ['POST', '/api/authors', self::TEXT, true, 415, 'Type de contenu non supporté.', 'text/plain'];
        yield 'POST /api/authors 422' => ['POST', '/api/authors', ['name' => ''], true, 422, 'name: Cette valeur ne doit pas être vide.'];
        yield 'GET /api/authors/{id} 401' => ['GET', '/api/authors/{author}', null, self::BAD_TOKEN, 401, self::TOKEN_INVALID];
        yield 'GET /api/authors/{id} 404' => ['GET', '/api/authors/999999', null, false, 404, 'Auteur introuvable.'];
        yield 'PUT /api/authors/{id} 400' => ['PUT', '/api/authors/{author}', self::MALFORMED, true, 400, 'Requête invalide.'];
        yield 'PUT /api/authors/{id} 401' => ['PUT', '/api/authors/{author}', self::AUTHOR, false, 401, self::TOKEN_MISSING];
        yield 'PUT /api/authors/{id} 404' => ['PUT', '/api/authors/999999', self::AUTHOR, true, 404, 'Auteur introuvable.'];
        yield 'PUT /api/authors/{id} 415' => ['PUT', '/api/authors/{author}', self::TEXT, true, 415, 'Type de contenu non supporté.', 'text/plain'];
        yield 'PUT /api/authors/{id} 422' => ['PUT', '/api/authors/{author}', ['name' => 'Colette', 'birthYear' => 'vers 1873'], true, 422, 'birthYear: Cette valeur doit être de type int|null.'];
        yield 'DELETE /api/authors/{id} 401' => ['DELETE', '/api/authors/{author}', null, false, 401, self::TOKEN_MISSING];
        yield 'DELETE /api/authors/{id} 404' => ['DELETE', '/api/authors/999999', null, true, 404, 'Auteur introuvable.'];
        yield 'DELETE /api/authors/{id} 409' => ['DELETE', '/api/authors/{author}', null, true, 409, 'Cet auteur a encore des livres : supprimez-les d\'abord.'];

        // Livres
        yield 'GET /api/books 400' => ['GET', '/api/books?limit=0', null, false, 400, self::LIMIT];
        yield 'GET /api/books 401' => ['GET', '/api/books', null, self::BAD_TOKEN, 401, self::TOKEN_INVALID];
        yield 'POST /api/books 400' => ['POST', '/api/books', self::MALFORMED, true, 400, 'Requête invalide.'];
        yield 'POST /api/books 401' => ['POST', '/api/books', self::BOOK, false, 401, self::TOKEN_MISSING];
        yield 'POST /api/books 409' => ['POST', '/api/books', ['isbn' => '9782253000013'] + self::BOOK, true, 409, 'Un livre a déjà cet ISBN.'];
        yield 'POST /api/books 415' => ['POST', '/api/books', self::TEXT, true, 415, 'Type de contenu non supporté.', 'text/plain'];
        yield 'POST /api/books 422' => ['POST', '/api/books', ['authorId' => 999999] + self::BOOK, true, 422, 'Auteur 999999 introuvable.'];
        yield 'GET /api/books/{id} 401' => ['GET', '/api/books/{book}', null, self::BAD_TOKEN, 401, self::TOKEN_INVALID];
        yield 'GET /api/books/{id} 404' => ['GET', '/api/books/999999', null, false, 404, 'Livre introuvable.'];
        yield 'PUT /api/books/{id} 400' => ['PUT', '/api/books/{book}', self::MALFORMED, true, 400, 'Requête invalide.'];
        yield 'PUT /api/books/{id} 401' => ['PUT', '/api/books/{book}', self::BOOK, false, 401, self::TOKEN_MISSING];
        yield 'PUT /api/books/{id} 404' => ['PUT', '/api/books/999999', self::BOOK, true, 404, 'Livre introuvable.'];
        yield 'PUT /api/books/{id} 409' => ['PUT', '/api/books/{book}', ['isbn' => '9782253000013'] + self::BOOK, true, 409, 'Un livre a déjà cet ISBN.'];
        yield 'PUT /api/books/{id} 415' => ['PUT', '/api/books/{book}', self::TEXT, true, 415, 'Type de contenu non supporté.', 'text/plain'];
        yield 'PUT /api/books/{id} 422' => ['PUT', '/api/books/{book}', ['copies' => 0] + self::BOOK, true, 422, 'copies: Cette valeur doit être comprise entre 1 et 20.'];
        yield 'DELETE /api/books/{id} 401' => ['DELETE', '/api/books/{book}', null, false, 401, self::TOKEN_MISSING];
        yield 'DELETE /api/books/{id} 404' => ['DELETE', '/api/books/999999', null, true, 404, 'Livre introuvable.'];
        yield 'DELETE /api/books/{id} 409' => ['DELETE', '/api/books/{lentBook}', null, true, 409, 'Ce livre a un emprunt en cours.'];

        // Emprunts
        yield 'GET /api/loans 400' => ['GET', '/api/loans?limit=51', null, false, 400, self::LIMIT];
        yield 'GET /api/loans 401' => ['GET', '/api/loans', null, self::BAD_TOKEN, 401, self::TOKEN_INVALID];
        yield 'POST /api/loans 400' => ['POST', '/api/loans', self::MALFORMED, true, 400, 'Requête invalide.'];
        yield 'POST /api/loans 401' => ['POST', '/api/loans', self::LOAN, false, 401, self::TOKEN_MISSING];
        yield 'POST /api/loans 409' => ['POST', '/api/loans', ['bookId' => '{lentBook}'] + self::LOAN, true, 409, 'Aucun exemplaire disponible pour ce livre.'];
        yield 'POST /api/loans 415' => ['POST', '/api/loans', self::TEXT, true, 415, 'Type de contenu non supporté.', 'text/plain'];
        yield 'POST /api/loans 422' => ['POST', '/api/loans', ['bookId' => 999999] + self::LOAN, true, 422, 'Livre 999999 introuvable.'];
        yield 'GET /api/loans/{id} 401' => ['GET', '/api/loans/{returnedLoan}', null, self::BAD_TOKEN, 401, self::TOKEN_INVALID];
        yield 'GET /api/loans/{id} 404' => ['GET', '/api/loans/999999', null, false, 404, 'Emprunt introuvable.'];
        yield 'POST /api/loans/{id}/return 401' => ['POST', '/api/loans/{returnedLoan}/return', null, false, 401, self::TOKEN_MISSING];
        yield 'POST /api/loans/{id}/return 404' => ['POST', '/api/loans/999999/return', null, true, 404, 'Emprunt introuvable.'];
        yield 'POST /api/loans/{id}/return 409' => ['POST', '/api/loans/{returnedLoan}/return', null, true, 409, 'Cet emprunt est déjà rendu.'];
    }

    /**
     * @param array<mixed>|string|null $body
     */
    #[DataProvider('documentedErrors')]
    public function testDocumentedError(string $method, string $path, array|string|null $body, bool|string $auth, int $status, string $detail, string $contentType = 'application/json'): void
    {
        $headers = \is_string($auth) ? ['Authorization' => 'Bearer '.$auth] : [];
        if (\is_string($body)) {
            $headers['Content-Type'] = $contentType;
        }

        $this->request($method, $this->resolve($path), \is_array($body) ? $this->resolveBody($body) : $body, true === $auth, $headers);

        $this->assertProblem($status, $detail);
        $this->assertMatchesContract(self::operationPath($path), strtolower($method));
    }

    public function testEveryDocumentedErrorHasACase(): void
    {
        $documented = [];
        $contract = Yaml::parseFile(\dirname(__DIR__, 2).'/docs/openapi.yaml');
        $this->assertIsArray($contract);
        foreach ($contract['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                foreach (array_keys($operation['responses'] ?? []) as $code) {
                    if ((int) $code >= 400) {
                        $documented[] = strtoupper($method).' '.$path.' '.$code;
                    }
                }
            }
        }

        $cases = [];
        foreach (self::documentedErrors() as [$method, $path, , , $status]) {
            $cases[] = $method.' '.self::operationPath($path).' '.$status;
        }

        sort($documented);
        sort($cases);
        $this->assertSame($documented, $cases);
    }

    /**
     * Chemin de l'opération dans le contrat : sans query string, chaque identifiant devient {id}.
     */
    private static function operationPath(string $path): string
    {
        return (string) preg_replace('#/(\{\w+\}|\d+)(?=/|$)#', '/{id}', strtok($path, '?'));
    }

    private function resolve(string $text): string
    {
        return strtr($text, array_map('strval', $this->ids()));
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<mixed>
     */
    private function resolveBody(array $body): array
    {
        $ids = $this->ids();
        array_walk_recursive($body, static function (mixed &$value) use ($ids): void {
            if (\is_string($value) && isset($ids[$value])) {
                $value = $ids[$value];
            }
        });

        return $body;
    }

    /**
     * @return array<string, int>
     */
    private function ids(): array
    {
        $books = $this->entityManager()->getRepository(Book::class);
        $returnedLoan = $this->entityManager()->getRepository(Loan::class)->findOneBy(['borrower.name' => 'Léa Martin']);

        return [
            '{author}' => $this->authorId('Ursula Le Guin'),
            '{book}' => (int) $books->findOneBy(['title' => 'La Place'])?->getId(),
            '{lentBook}' => (int) $books->findOneBy(['title' => 'Le Soulier de satin'])?->getId(),
            '{returnedLoan}' => (int) $returnedLoan?->getId(),
        ];
    }
}

<?php

namespace App\Tests\Controller;

use App\Entity\Book;
use App\Entity\Loan;
use App\Tests\Api\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Données de démonstration : un emprunt rendu (Léa Martin), un en retard depuis le 22 novembre (Hugo Bernard),
 * un en cours jusqu'au 22 décembre sur « Le Soulier de satin », dont c'est le seul exemplaire (Camille Durand).
 */
final class LoanControllerTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const array BORROWER = ['name' => 'Inès Moreau', 'email' => 'ines@example.com'];

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-02 10:00:00 UTC');
    }

    private function bookId(string $title): int
    {
        $book = $this->entityManager()->getRepository(Book::class)->findOneBy(['title' => $title]);
        self::assertNotNull($book, \sprintf('Livre « %s » absent des données de démonstration.', $title));

        return (int) $book->getId();
    }

    private function loanId(string $borrowerName): int
    {
        $loan = $this->entityManager()->getRepository(Loan::class)->findOneBy(['borrower.name' => $borrowerName]);
        self::assertNotNull($loan, \sprintf('Emprunt de « %s » absent des données de démonstration.', $borrowerName));

        return (int) $loan->getId();
    }

    public function testCreateMapsTheNestedBorrower(): void
    {
        $bookId = $this->bookId('Les Dépossédés');

        $this->request('POST', '/api/loans', ['bookId' => $bookId, 'borrower' => self::BORROWER], auth: true);

        $this->assertResponseStatusCodeSame(201);
        $body = $this->json();
        $this->assertSame('/api/loans/'.$body['id'], $this->client->getResponse()->headers->get('Location'));
        $this->assertSame([
            'id' => $body['id'],
            'book' => ['id' => $bookId, 'title' => 'Les Dépossédés'],
            'borrower' => self::BORROWER,
            'borrowedAt' => '2026-12-02T10:00:00+00:00',
            'dueAt' => '2026-12-23T10:00:00+00:00',
            'returnedAt' => null,
            'status' => 'ongoing',
        ], $body);
        $this->assertMatchesContract('/api/loans', 'post');

        $this->entityManager()->clear();
        $loan = $this->entityManager()->find(Loan::class, $body['id']);
        $this->assertNotNull($loan);
        $this->assertSame(['Inès Moreau', 'ines@example.com'], [$loan->getBorrower()->getName(), $loan->getBorrower()->getEmail()]);
    }

    public function testNestedViolationsHaveTheirPath(): void
    {
        $this->request('POST', '/api/loans', [
            'bookId' => $this->bookId('Les Dépossédés'),
            'borrower' => ['name' => '', 'email' => 'pas-un-email'],
        ], auth: true);

        $this->assertProblem(422);
        $this->assertSame([
            'borrower.email' => 'Cette valeur n\'est pas une adresse e-mail valide.',
            'borrower.name' => 'Cette valeur ne doit pas être vide.',
        ], $this->violations());
        $this->assertMatchesContract('/api/loans', 'post');
    }

    public function testBorrowerNameOfSpacesOnlyIs422(): void
    {
        $this->request('POST', '/api/loans', [
            'bookId' => $this->bookId('Les Dépossédés'),
            'borrower' => ['name' => '   '] + self::BORROWER,
        ], auth: true);

        $this->assertProblem(422);
        $this->assertSame(['borrower.name' => 'Cette valeur ne doit pas être vide.'], $this->violations());
    }

    public function testUnknownFieldsAre422AtEveryLevel(): void
    {
        $this->request('POST', '/api/loans', [
            'bookId' => $this->bookId('Les Dépossédés'),
            'borrower' => self::BORROWER + ['phone' => '0600000000'],
            'note' => 'à rendre vite',
        ], auth: true);

        $this->assertProblem(422);
        $this->assertSame([
            'borrower.phone' => 'Ce champ n\'était pas attendu.',
            'note' => 'Ce champ n\'était pas attendu.',
        ], $this->violations());
        $this->assertMatchesContract('/api/loans', 'post');
        $this->assertCount(3, $this->entityManager()->getRepository(Loan::class)->findAll());
    }

    public function testUnknownBookIs422(): void
    {
        $this->request('POST', '/api/loans', ['bookId' => 999999, 'borrower' => self::BORROWER], auth: true);

        $this->assertProblem(422, 'Livre 999999 introuvable.');
        $this->assertMatchesContract('/api/loans', 'post');
    }

    public function testNoCopyLeftIs409(): void
    {
        $this->request('POST', '/api/loans', ['bookId' => $this->bookId('Le Soulier de satin'), 'borrower' => self::BORROWER], auth: true);

        $this->assertProblem(409, 'Aucun exemplaire disponible pour ce livre.');
        $this->assertMatchesContract('/api/loans', 'post');
        $this->assertCount(3, $this->entityManager()->getRepository(Loan::class)->findAll());
    }

    public function testBodyThatIsNotAnObjectIsA422InFrench(): void
    {
        $this->assertNonObjectBodiesAre422('/api/loans');
    }

    public function testReturnThenReturnAgain(): void
    {
        $id = $this->loanId('Camille Durand');
        self::mockTime('2026-12-04 15:30:00 UTC');

        $this->request('POST', '/api/loans/'.$id.'/return', auth: true);

        $this->assertResponseIsSuccessful();
        $this->assertSame(['returned', '2026-12-04T15:30:00+00:00'], [$this->json()['status'], $this->json()['returnedAt']]);
        $this->assertMatchesContract('/api/loans/{id}/return', 'post');

        $this->request('POST', '/api/loans/'.$id.'/return', auth: true);

        $this->assertProblem(409, 'Cet emprunt est déjà rendu.');
        $this->assertMatchesContract('/api/loans/{id}/return', 'post');
    }

    public function testReturnFreesTheLastCopy(): void
    {
        $this->request('POST', '/api/loans/'.$this->loanId('Camille Durand').'/return', auth: true);
        $this->request('POST', '/api/loans', ['bookId' => $this->bookId('Le Soulier de satin'), 'borrower' => self::BORROWER], auth: true);

        $this->assertResponseStatusCodeSame(201);
    }

    public function testReturnNeedsTheTokenAndAKnownLoan(): void
    {
        $this->request('POST', '/api/loans/'.$this->loanId('Camille Durand').'/return');
        $this->assertProblem(401, 'Jeton d\'accès requis.');

        $this->request('POST', '/api/loans/999999/return', auth: true);
        $this->assertProblem(404, 'Emprunt introuvable.');
        $this->assertMatchesContract('/api/loans/{id}/return', 'post');
    }

    public function testListIsPaginated(): void
    {
        $this->request('GET', '/api/loans?limit=2', auth: true);

        $this->assertResponseIsSuccessful();
        $body = $this->json();
        $this->assertSame([1, 2, 3], [$body['page'], $body['limit'], $body['total']]);
        $this->assertSame(['Léa Martin', 'Hugo Bernard'], array_column(array_column($body['items'], 'borrower'), 'name'));
        $this->assertSame('3', $this->client->getResponse()->headers->get('X-Total-Count'));
        $this->assertStringContainsString('rel="next"', (string) $this->client->getResponse()->headers->get('Link'));
        $this->assertMatchesContract('/api/loans', 'get');
    }

    public function testStatusFilterAndInvalidStatusIgnored(): void
    {
        $this->request('GET', '/api/loans?status=overdue', auth: true);

        $this->assertSame(['Hugo Bernard'], array_column(array_column($this->json()['items'], 'borrower'), 'name'));
        $this->assertSame(1, $this->json()['total']);
        $this->assertStringContainsString('status=overdue', (string) $this->client->getResponse()->headers->get('Link'));
        $this->assertMatchesContract('/api/loans', 'get');

        foreach (['ongoing' => ['Camille Durand'], 'returned' => ['Léa Martin']] as $status => $names) {
            $this->request('GET', '/api/loans?status='.$status, auth: true);
            $this->assertSame($names, array_column(array_column($this->json()['items'], 'borrower'), 'name'), $status);
        }

        $this->request('GET', '/api/loans?status=lost&page=abc', auth: true);

        $this->assertResponseIsSuccessful();
        $this->assertSame([3, 1], [$this->json()['total'], $this->json()['page']]);
        $this->assertMatchesContract('/api/loans', 'get');
    }

    public function testLimitOutOfRangeIs400(): void
    {
        $this->request('GET', '/api/loans?limit=500', auth: true);

        $this->assertProblem(400);
        $this->assertSame(['limit' => 'Cette valeur doit être comprise entre 1 et 50.'], $this->violations());
        $this->assertMatchesContract('/api/loans', 'get');
    }

    public function testOverdueIsComputedFromTheClock(): void
    {
        $id = $this->loanId('Hugo Bernard');

        self::mockTime('2026-11-22 10:00:00 UTC');
        $this->request('GET', '/api/loans/'.$id, auth: true);
        $this->assertSame('ongoing', $this->json()['status']);
        $this->assertMatchesContract('/api/loans/{id}', 'get');

        self::mockTime('2026-11-22 10:00:01 UTC');
        $this->request('GET', '/api/loans/'.$id, auth: true);
        $this->assertSame('overdue', $this->json()['status']);
        $this->assertSame('2026-11-22T10:00:00+00:00', $this->json()['dueAt']);

        self::mockTime('2026-11-22 10:00:00 UTC');
        $this->request('GET', '/api/loans?status=overdue', auth: true);
        $this->assertSame(0, $this->json()['total'], 'Le filtre suit la même horloge que le statut.');
    }

    public function testUnknownLoanIs404(): void
    {
        $this->request('GET', '/api/loans/999999', auth: true);

        $this->assertProblem(404, 'Emprunt introuvable.');
        $this->assertMatchesContract('/api/loans/{id}', 'get');
    }

    public function testReadingLoansNeedsTheToken(): void
    {
        // Nom et email des emprunteurs : la lecture des emprunts n'est pas publique, contrairement aux auteurs et aux livres.
        foreach (['/api/loans', '/api/loans/'.$this->loanId('Hugo Bernard')] as $path) {
            $this->request('GET', $path);

            $this->assertProblem(401, 'Jeton d\'accès requis.');
            $this->assertSame('Bearer', $this->client->getResponse()->headers->get('WWW-Authenticate'));
        }
        $this->assertMatchesContract('/api/loans/{id}', 'get');
    }

    public function testCreateNeedsTheToken(): void
    {
        $this->request('POST', '/api/loans', ['bookId' => $this->bookId('Les Dépossédés'), 'borrower' => self::BORROWER]);

        $this->assertProblem(401, 'Jeton d\'accès requis.');
        $this->assertMatchesContract('/api/loans', 'post');
    }
}

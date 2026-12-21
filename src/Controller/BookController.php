<?php

namespace App\Controller;

use App\Api\AuthorIdTransformer;
use App\Api\MapJsonPayload;
use App\Api\Paginated;
use App\Dto\BookFilter;
use App\Dto\BookInput;
use App\Entity\Book;
use App\Repository\BookRepository;
use App\Repository\LoanRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/books', requirements: ['id' => '\d+'])]
final class BookController extends AbstractController
{
    private const array READ = ['groups' => ['book:read']];
    private const string DUPLICATE_ISBN = 'Un livre a déjà cet ISBN.';

    #[Route('', name: 'api_books_list', methods: ['GET'])]
    public function list(
        BookRepository $books,
        Paginated $paginated,
        // skip_invalid_attributes : un filtre inutilisable est ignoré ; une limite hors bornes reste une 400 (validation).
        #[MapQueryString(
            serializationContext: ['skip_invalid_attributes' => true],
            validationFailedStatusCode: Response::HTTP_BAD_REQUEST,
        )] BookFilter $filter = new BookFilter(),
    ): JsonResponse {
        $routeParams = array_filter(
            ['genre' => $filter->genre?->value, 'authorId' => $filter->authorId, 'year' => $filter->year],
            static fn (mixed $value): bool => null !== $value,
        );

        return $paginated->response($books->paginate($filter), $filter, 'api_books_list', $routeParams, self::READ['groups']);
    }

    #[Route('', name: 'api_books_create', methods: ['POST'])]
    public function create(
        #[MapJsonPayload] BookInput $input,
        AuthorIdTransformer $authorId,
        BookRepository $books,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $this->assertIsbnIsFree($books, $input->isbn);

        // map($input, Book::class) échouerait : le constructeur exige createdAt, que le mapper ne sait pas fournir.
        // Comme pour les auteurs, le constructeur reçoit l'horloge ; l'auteur vient du même transformateur que pour le PUT.
        $book = new Book($input->title, $input->isbn, $input->year, $input->genre, $input->copies, $authorId($input->authorId, $input, null), new DatePoint());
        $entityManager->persist($book);
        $this->flush($entityManager, $input->authorId);

        return $this->json($book, Response::HTTP_CREATED, [
            'Location' => $this->generateUrl('api_books_show', ['id' => $book->getId()]),
        ], self::READ);
    }

    #[Route('/{id}', name: 'api_books_show', methods: ['GET'])]
    public function show(#[MapEntity(message: 'Livre introuvable.')] Book $book): JsonResponse
    {
        return $this->json($book, context: self::READ);
    }

    #[Route('/{id}', name: 'api_books_replace', methods: ['PUT'])]
    public function replace(
        #[MapEntity(message: 'Livre introuvable.')] Book $book,
        #[MapJsonPayload] BookInput $input,
        ObjectMapperInterface $mapper,
        BookRepository $books,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $this->assertIsbnIsFree($books, $input->isbn, $book);
        $mapper->map($input, $book);
        $this->flush($entityManager, $input->authorId);

        return $this->json($book, context: self::READ);
    }

    #[Route('/{id}', name: 'api_books_delete', methods: ['DELETE'])]
    public function delete(
        #[MapEntity(message: 'Livre introuvable.')] Book $book,
        BookRepository $books,
        LoanRepository $loans,
        EntityManagerInterface $entityManager,
    ): Response {
        $entityManager->wrapInTransaction(function () use ($book, $books, $loans, $entityManager): void {
            // Même verrou que LoanService::borrow() : un emprunt qui s'écrit en ce moment est fini avant le comptage.
            // Sans lui, la suppression ne le verrait pas et l'emporterait sans bruit (ON DELETE CASCADE).
            // Si une suppression simultanée est passée avant (lockForWriting() rend false), remove() ne supprime
            // plus rien et la réponse reste 204 : le livre n'existe plus, comme demandé.
            $books->lockForWriting($book);
            if ($loans->hasOngoingLoans($book)) {
                throw new ConflictHttpException('Ce livre a un emprunt en cours.');
            }
            // Les emprunts rendus partent avec le livre : la clé étrangère de Loan::book est en ON DELETE CASCADE.
            $entityManager->remove($book);
        });

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function assertIsbnIsFree(BookRepository $books, string $isbn, ?Book $current = null): void
    {
        $existing = $books->findOneByIsbn($isbn);
        if (null !== $existing && $existing !== $current) {
            throw new ConflictHttpException(self::DUPLICATE_ISBN);
        }
    }

    /**
     * Les contrôles d'avant ne voient pas les requêtes simultanées : la base a le dernier mot.
     * - Deux livres du même ISBN passent tous deux assertIsbnIsFree() : l'index unique refuse le second (409).
     * - L'auteur, trouvé par AuthorIdTransformer, est supprimé avant l'INSERT ou l'UPDATE : la clé étrangère refuse,
     *   et la réponse est celle d'un auteur inconnu (422).
     */
    private function flush(EntityManagerInterface $entityManager, int $authorId): void
    {
        try {
            $entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new ConflictHttpException(self::DUPLICATE_ISBN, $e);
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new UnprocessableEntityHttpException(\sprintf('Auteur %d introuvable.', $authorId), $e);
        }
    }
}

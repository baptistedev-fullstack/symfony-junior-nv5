<?php

namespace App\Controller;

use App\Api\MapJsonPayload;
use App\Api\Paginated;
use App\Api\PaginationQuery;
use App\Dto\AuthorInput;
use App\Entity\Author;
use App\Repository\AuthorRepository;
use App\Repository\BookRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/authors', requirements: ['id' => '\d+'])]
final class AuthorController extends AbstractController
{
    private const array READ = ['groups' => ['author:read']];
    private const array ITEM = ['groups' => ['author:read', 'author:item']];
    private const string HAS_BOOKS = 'Cet auteur a encore des livres : supprimez-les d\'abord.';

    #[Route('', name: 'api_authors_list', methods: ['GET'])]
    public function list(
        AuthorRepository $authors,
        Paginated $paginated,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] PaginationQuery $query = new PaginationQuery(),
    ): JsonResponse {
        return $paginated->response($authors->paginate($query), $query, 'api_authors_list', [], self::READ['groups']);
    }

    #[Route('', name: 'api_authors_create', methods: ['POST'])]
    public function create(
        #[MapJsonPayload] AuthorInput $input,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        // createdAt n'est pas dans le corps : le constructeur l'exige, l'ObjectMapper ne saurait pas le fournir.
        // new DatePoint() lit l'horloge globale de symfony/clock (celle que ClockSensitiveTrait remplace en test).
        $author = new Author($input->name, $input->birthYear, new DatePoint());
        $entityManager->persist($author);
        $entityManager->flush();

        return $this->json($author, Response::HTTP_CREATED, [
            'Location' => $this->generateUrl('api_authors_show', ['id' => $author->getId()]),
        ], self::READ);
    }

    #[Route('/{id}', name: 'api_authors_show', methods: ['GET'])]
    public function show(#[MapEntity(message: 'Auteur introuvable.')] Author $author): JsonResponse
    {
        return $this->json($author, context: self::ITEM);
    }

    #[Route('/{id}', name: 'api_authors_replace', methods: ['PUT'])]
    public function replace(
        #[MapEntity(message: 'Auteur introuvable.')] Author $author,
        #[MapJsonPayload] AuthorInput $input,
        ObjectMapperInterface $mapper,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $mapper->map($input, $author);
        $entityManager->flush();

        return $this->json($author, context: self::READ);
    }

    #[Route('/{id}', name: 'api_authors_delete', methods: ['DELETE'])]
    public function delete(
        #[MapEntity(message: 'Auteur introuvable.')] Author $author,
        BookRepository $books,
        EntityManagerInterface $entityManager,
    ): Response {
        // Refusé ici, avec un 409 expliqué, dans le cas courant.
        if ($books->existsForAuthor($author)) {
            throw new ConflictHttpException(self::HAS_BOOKS);
        }
        $entityManager->remove($author);
        try {
            $entityManager->flush();
        } catch (ForeignKeyConstraintViolationException $e) {
            // Un livre écrit pour cet auteur par une requête simultanée, après le contrôle : la clé étrangère a le
            // dernier mot. Même réponse que le contrôle, et non une 500.
            throw new ConflictHttpException(self::HAS_BOOKS, $e);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

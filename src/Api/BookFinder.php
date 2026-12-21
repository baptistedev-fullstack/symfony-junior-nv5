<?php

namespace App\Api;

use App\Entity\Book;
use App\Repository\BookRepository;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Trouve le livre désigné par le bookId d'un corps, ou refuse le corps en 422. LoanController l'appelle lui-même :
 * ce n'est pas un transformateur de l'ObjectMapper (voir AuthorIdTransformer pour cette forme).
 */
final readonly class BookFinder
{
    public function __construct(private BookRepository $books)
    {
    }

    public function find(int $id): Book
    {
        // Le dépôt rend null pour un identifiant hors de la colonne integer : 422, pas 500.
        return $this->books->find($id)
            ?? throw new UnprocessableEntityHttpException(\sprintf('Livre %d introuvable.', $id));
    }
}

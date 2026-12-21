<?php

namespace App\Api;

use App\Entity\Book;
use App\Repository\BookRepository;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Transforme un identifiant de livre du corps (bookId) en entité Book. Appelé par LoanController : aucun #[Map] ne
 * l'utilise, d'où un service simple, sans TransformCallableInterface (voir AuthorIdTransformer pour l'autre forme).
 */
final readonly class BookIdTransformer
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

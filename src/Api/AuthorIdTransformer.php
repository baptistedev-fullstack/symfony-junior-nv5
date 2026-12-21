<?php

namespace App\Api;

use App\Dto\BookInput;
use App\Entity\Author;
use App\Entity\Book;
use App\Repository\AuthorRepository;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\ObjectMapper\TransformCallableInterface;

/**
 * Transforme un identifiant d'auteur du corps (authorId) en entité Author pour la relation `author` du livre.
 *
 * @implements TransformCallableInterface<BookInput, Book>
 */
final readonly class AuthorIdTransformer implements TransformCallableInterface
{
    public function __construct(private AuthorRepository $authors)
    {
    }

    public function __invoke(mixed $value, object $source, ?object $target): Author
    {
        \assert(\is_int($value));

        // Le dépôt rend null pour un identifiant hors de la colonne integer : 422, pas 500.
        return $this->authors->find($value)
            ?? throw new UnprocessableEntityHttpException(\sprintf('Auteur %d introuvable.', $value));
    }
}

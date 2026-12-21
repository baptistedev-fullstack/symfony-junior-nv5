<?php

namespace App\Api;

use App\Dto\LoanInput;
use App\Entity\Book;
use App\Entity\Loan;
use App\Repository\BookRepository;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\ObjectMapper\TransformCallableInterface;

/**
 * Transforme un identifiant de livre du corps (bookId) en entité Book. Appelé par LoanController ; il implémente
 * TransformCallableInterface comme AuthorIdTransformer, pour rester utilisable dans un #[Map(transform: …)].
 *
 * @implements TransformCallableInterface<LoanInput, Loan>
 */
final readonly class BookIdTransformer implements TransformCallableInterface
{
    public function __construct(private BookRepository $books)
    {
    }

    public function __invoke(mixed $value, object $source, ?object $target): Book
    {
        \assert(\is_int($value));

        // Le dépôt rend null pour un identifiant hors de la colonne integer : 422, pas 500.
        return $this->books->find($value)
            ?? throw new UnprocessableEntityHttpException(\sprintf('Livre %d introuvable.', $value));
    }
}

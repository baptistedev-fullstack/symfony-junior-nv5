<?php

namespace App\Dto;

use App\Api\AuthorIdTransformer;
use App\Entity\Book;
use App\Library\Genre;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Corps de POST et PUT /api/books. L'ObjectMapper copie ses champs dans l'entité Book.
 * Le genre est une enum : une valeur inconnue est refusée en 422 par le serializer, et l'enum est convertie toute seule.
 */
#[Map(target: Book::class)]
final class BookInput
{
    public const int MIN_YEAR = 1450;

    public function __construct(
        // trim : un texte fait seulement d'espaces compte comme vide (la valeur enregistrée, elle, n'est pas rognée).
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 200)]
        public string $title,
        // 13 chiffres, sans tiret : Isbn accepte les tirets, le Regex les refuse d'abord.
        #[Assert\Sequentially([
            new Assert\Regex('/^\d{13}$/', message: 'L\'ISBN doit comporter 13 chiffres, sans tiret.'),
            new Assert\Isbn(type: Assert\Isbn::ISBN_13),
        ])]
        public string $isbn,
        public int $year,
        public Genre $genre,
        #[Assert\Range(min: 1, max: 20)]
        public int $copies,
        #[Map(target: 'author', transform: AuthorIdTransformer::class)]
        public int $authorId,
    ) {
    }

    /**
     * Range ne peut pas lire l'année courante dans un attribut : la borne haute est calculée ici, d'après l'horloge.
     */
    #[Assert\Callback]
    public function validateYear(ExecutionContextInterface $context): void
    {
        $maxYear = (int) new DatePoint()->format('Y') + 1;
        if ($this->year < self::MIN_YEAR || $this->year > $maxYear) {
            $context->buildViolation('This value should be between {{ min }} and {{ max }}.')
                ->setParameter('{{ min }}', (string) self::MIN_YEAR)
                ->setParameter('{{ max }}', (string) $maxYear)
                ->atPath('year')
                ->addViolation();
        }
    }
}

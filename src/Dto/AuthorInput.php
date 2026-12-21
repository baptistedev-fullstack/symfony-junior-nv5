<?php

namespace App\Dto;

use App\Entity\Author;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Corps de POST et PUT /api/authors. L'ObjectMapper copie ses champs dans l'entité Author.
 */
#[Map(target: Author::class)]
final class AuthorInput
{
    public const int MIN_BIRTH_YEAR = -3000;

    public function __construct(
        // trim : un texte fait seulement d'espaces compte comme vide (la valeur enregistrée, elle, n'est pas rognée).
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        public ?int $birthYear = null,
    ) {
    }

    /**
     * Range ne peut pas lire l'année courante dans un attribut : la borne haute est calculée ici, d'après l'horloge.
     */
    #[Assert\Callback]
    public function validateBirthYear(ExecutionContextInterface $context): void
    {
        $currentYear = (int) new DatePoint()->format('Y');
        if (null !== $this->birthYear && ($this->birthYear < self::MIN_BIRTH_YEAR || $this->birthYear > $currentYear)) {
            $context->buildViolation('This value should be between {{ min }} and {{ max }}.')
                ->setParameter('{{ min }}', (string) self::MIN_BIRTH_YEAR)
                ->setParameter('{{ max }}', (string) $currentYear)
                ->atPath('birthYear')
                ->addViolation();
        }
    }
}

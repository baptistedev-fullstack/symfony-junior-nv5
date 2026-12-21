<?php

namespace App\Dto;

use App\Entity\Borrower;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * L'emprunteur dans le corps de POST /api/loans. Sans #[Map(target: Borrower::class)], l'ObjectMapper ne saurait
 * pas en faire un Borrower : une 500 (« Expected argument of type App\Entity\Borrower »).
 */
#[Map(target: Borrower::class)]
final class BorrowerInput
{
    public function __construct(
        // trim : un texte fait seulement d'espaces compte comme vide (la valeur enregistrée, elle, n'est pas rognée).
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public string $email,
    ) {
    }
}

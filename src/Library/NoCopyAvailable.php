<?php

namespace App\Library;

use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;

/**
 * Tous les exemplaires du livre sont empruntés. Exception métier : #[WithHttpStatus] en fait une 409, avec ce message.
 */
#[WithHttpStatus(409)]
final class NoCopyAvailable extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Aucun exemplaire disponible pour ce livre.');
    }
}

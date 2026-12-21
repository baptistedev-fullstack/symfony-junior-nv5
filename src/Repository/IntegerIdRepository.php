<?php

namespace App\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;

/**
 * Dépôt d'une entité à identifiant integer : find() d'un identifiant hors de la colonne rend null, sans requête.
 * #[MapEntity] et les transformateurs passent par find() : /api/books/2147483648 donne une 404, pas une 500.
 *
 * @template T of object
 *
 * @extends ServiceEntityRepository<T>
 */
abstract class IntegerIdRepository extends ServiceEntityRepository
{
    /**
     * @return T|null
     */
    public function find(mixed $id, LockMode|int|null $lockMode = null, ?int $lockVersion = null): ?object
    {
        if (!Int4::contains($id)) {
            return null;
        }

        // Sans mode de verrou, l'appel garde la valeur par défaut de Doctrine (lui passer null est déprécié).
        return null === $lockMode ? parent::find($id) : parent::find($id, $lockMode, $lockVersion);
    }
}

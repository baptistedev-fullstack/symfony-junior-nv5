<?php

namespace App\Repository;

/**
 * Bornes d'une colonne integer de PostgreSQL (int4) : identifiants et années.
 * Un entier PHP au-delà n'existe pas en base, et PostgreSQL refuserait la requête d'une erreur (une 500).
 */
final class Int4
{
    public const int MIN = -2_147_483_648;
    public const int MAX = 2_147_483_647;

    public static function contains(mixed $value): bool
    {
        return false !== filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => self::MIN, 'max_range' => self::MAX]]);
    }
}

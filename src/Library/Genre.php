<?php

namespace App\Library;

enum Genre: string
{
    case Novel = 'novel';
    case Essay = 'essay';
    case Poetry = 'poetry';
    case Theatre = 'theatre';
    case Comic = 'comic';

    public function label(): string
    {
        return match ($this) {
            self::Novel => 'Roman',
            self::Essay => 'Essai',
            self::Poetry => 'Poésie',
            self::Theatre => 'Théâtre',
            self::Comic => 'Bande dessinée',
        };
    }
}

<?php

namespace App\Tests\Entity;

use App\Library\Genre;
use PHPUnit\Framework\TestCase;

final class BookTest extends TestCase
{
    public function testGenreLabelsAreFrench(): void
    {
        $labels = array_map(static fn (Genre $genre): string => $genre->label(), Genre::cases());

        $this->assertSame(['Roman', 'Essai', 'Poésie', 'Théâtre', 'Bande dessinée'], $labels);
        $this->assertSame(['novel', 'essay', 'poetry', 'theatre', 'comic'], array_map(static fn (Genre $genre): string => $genre->value, Genre::cases()));
    }
}

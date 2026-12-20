<?php

namespace App\DataFixtures;

use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Borrower;
use App\Entity\Loan;
use App\Library\Genre;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Clock\MockClock;

/**
 * Quatre auteurs, dix livres et trois emprunts, toujours les mêmes : aucun hasard, et des dates tirées
 * d'une horloge figée au 2026-12-01 10:00 UTC. À cette date, un emprunt est rendu, un en retard, un en cours.
 */
class AppFixtures extends Fixture
{
    /**
     * Nom, année de naissance, puis titre, ISBN-13, année, genre et exemplaires de chaque livre.
     */
    private const array AUTHORS = [
        ['Ursula Le Guin', 1929, [
            ['Les Dépossédés', '9782253000013', 1974, Genre::Novel, 2],
            ['La Main gauche de la nuit', '9782253000020', 1969, Genre::Novel, 1],
            ['Le Langage de la nuit', '9782253000037', 1979, Genre::Essay, 1],
        ]],
        ['Annie Ernaux', 1940, [
            ['Les Années', '9782070360017', 2008, Genre::Essay, 3],
            ['La Place', '9782070360024', 1983, Genre::Novel, 2],
        ]],
        ['Paul Claudel', 1868, [
            ['Le Soulier de satin', '9782070360031', 1929, Genre::Theatre, 1],
            ['Cinq grandes odes', '9782070360048', 1910, Genre::Poetry, 2],
        ]],
        ['Marjane Satrapi', 1969, [
            ['Persepolis', '9782844140005', 2000, Genre::Comic, 2],
            ['Poulet aux prunes', '9782844140012', 2004, Genre::Comic, 1],
            ['Broderies', '9782844140029', 2003, Genre::Comic, 1],
        ]],
    ];

    public function load(ObjectManager $manager): void
    {
        $clock = new MockClock('2026-12-01 10:00:00 UTC');
        $now = $clock->now();

        /** @var list<Book> $books */
        $books = [];
        foreach (self::AUTHORS as [$name, $birthYear, $authorBooks]) {
            $author = new Author($name, $birthYear, $now);
            $manager->persist($author);

            foreach ($authorBooks as [$title, $isbn, $year, $genre, $copies]) {
                $book = new Book($title, $isbn, $year, $genre, $copies, $author, $now);
                $manager->persist($book);
                $books[] = $book;
            }
        }

        // Rendu : emprunté le 10 novembre, rendu le 20.
        $returned = new Loan($books[0], new Borrower('Léa Martin', 'lea.martin@example.com'), $now->modify('2026-11-10 10:00'));
        $returned->markReturned($now->modify('2026-11-20 10:00'));
        // En retard : emprunté le 1er novembre, dû le 22.
        $overdue = new Loan($books[3], new Borrower('Hugo Bernard', 'hugo.bernard@example.com'), $now->modify('2026-11-01 10:00'));
        // En cours : emprunté le jour même.
        $ongoing = new Loan($books[5], new Borrower('Camille Durand', 'camille.durand@example.com'), $now);

        foreach ([$returned, $overdue, $ongoing] as $loan) {
            $manager->persist($loan);
        }

        $manager->flush();
    }
}

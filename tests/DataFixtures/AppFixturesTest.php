<?php

namespace App\Tests\DataFixtures;

use App\DataFixtures\AppFixtures;
use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Loan;
use App\Library\Genre;
use App\Library\LoanStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;

final class AppFixturesTest extends KernelTestCase
{
    public function testFixturesLoad(): void
    {
        self::bootKernel();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        (new AppFixtures())->load($entityManager);
        $entityManager->clear();

        $this->assertCount(4, $entityManager->getRepository(Author::class)->findAll());
        $books = $entityManager->getRepository(Book::class)->findAll();
        $this->assertCount(10, $books);
        $genres = array_unique(array_map(static fn (Book $book): string => $book->getGenre()->value, $books));
        $this->assertCount(\count(Genre::cases()), $genres);

        $loans = $entityManager->getRepository(Loan::class)->findAll();
        $this->assertCount(3, $loans);
        $now = new DatePoint('2026-12-01 10:00 UTC');
        $statuses = array_map(static fn (Loan $loan): string => $loan->status($now)->value, $loans);
        sort($statuses);
        $this->assertSame([LoanStatus::Ongoing->value, LoanStatus::Overdue->value, LoanStatus::Returned->value], $statuses);
    }
}

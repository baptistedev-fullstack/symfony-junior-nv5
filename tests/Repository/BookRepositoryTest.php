<?php

namespace App\Tests\Repository;

use App\Entity\Book;
use App\Repository\BookRepository;
use App\Tests\LibraryTrait;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class BookRepositoryTest extends KernelTestCase
{
    use LibraryTrait;

    private BookRepository $books;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->books = static::getContainer()->get(BookRepository::class);
    }

    public function testExistsForAuthor(): void
    {
        $withBook = $this->createAuthor('Ursula Le Guin');
        $without = $this->createAuthor('Annie Ernaux');
        $this->createBook($withBook);
        $this->entityManager()->flush();

        $this->assertTrue($this->books->existsForAuthor($withBook));
        $this->assertFalse($this->books->existsForAuthor($without));
    }

    public function testFindOneByIsbn(): void
    {
        $book = $this->createBook($this->createAuthor(), '9782070360000');
        $this->entityManager()->flush();

        $this->assertSame($book, $this->books->findOneByIsbn('9782070360000'));
        $this->assertNotInstanceOf(Book::class, $this->books->findOneByIsbn('9780000000000'));
    }

    public function testIsbnIsUniqueInTheDatabase(): void
    {
        $author = $this->createAuthor();
        $this->createBook($author, '9782070360000');
        $this->createBook($author, '9782070360000');

        $this->expectException(UniqueConstraintViolationException::class);

        $this->entityManager()->flush();
    }
}

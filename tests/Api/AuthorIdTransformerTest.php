<?php

namespace App\Tests\Api;

use App\Api\AuthorIdTransformer;
use App\Dto\BookInput;
use App\Entity\Author;
use App\Entity\Book;
use App\Library\Genre;
use App\Tests\LibraryTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

final class AuthorIdTransformerTest extends KernelTestCase
{
    use LibraryTrait;

    public function testKnownIdGivesTheAuthor(): void
    {
        self::bootKernel();
        $author = $this->createAuthor();
        $this->entityManager()->flush();

        $result = static::getContainer()->get(AuthorIdTransformer::class)($author->getId(), new \stdClass(), null);

        $this->assertSame($author, $result);
    }

    public function testUnknownIdIs422(): void
    {
        self::bootKernel();

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage('Auteur 999999 introuvable.');

        static::getContainer()->get(AuthorIdTransformer::class)(999999, new \stdClass(), null);
    }

    public function testMapperFillsTheAuthorRelationOfAnExistingBook(): void
    {
        self::bootKernel();
        $old = $this->createAuthor('Ursula Le Guin');
        $new = $this->createAuthor('Annie Ernaux');
        $book = $this->createBook($old);
        $this->entityManager()->flush();

        $input = new BookInput('Les Années', '9782070360017', 2008, Genre::Essay, 3, (int) $new->getId());
        $result = static::getContainer()->get(ObjectMapperInterface::class)->map($input, $book);

        $this->assertSame($book, $result);
        $this->assertSame($new, $book->getAuthor());
        $this->assertSame([Genre::Essay, 3, 'Les Années'], [$book->getGenre(), $book->getCopies(), $book->getTitle()]);
        $this->assertInstanceOf(Book::class, $result);
        $this->assertInstanceOf(Author::class, $book->getAuthor());
    }
}

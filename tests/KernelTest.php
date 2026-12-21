<?php

namespace App\Tests;

use App\Entity\Author;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;

final class KernelTest extends KernelTestCase
{
    private string $previousTimezone;

    protected function setUp(): void
    {
        $this->previousTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        date_default_timezone_set($this->previousTimezone);
    }

    public function testDatesAreReadInUtcWhateverThePhpTimezone(): void
    {
        // Un php.ini réglé ailleurs. Le fuseau est imposé ici : le test prouve la même chose sur toutes les machines.
        date_default_timezone_set('America/New_York');
        self::bootKernel();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $author = new Author('Ursula Le Guin', 1929, new DatePoint('2027-01-04 10:00 Europe/Paris'));
        $entityManager->persist($author);
        $entityManager->flush();
        $entityManager->clear();

        // Relu depuis la base, et non rendu par la mémoire de Doctrine.
        $saved = $entityManager->find(Author::class, $author->getId());

        $this->assertInstanceOf(Author::class, $saved);
        $this->assertSame('2027-01-04T09:00:00+00:00', $saved->getCreatedAt()->format(\DATE_ATOM));
    }
}

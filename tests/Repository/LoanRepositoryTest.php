<?php

namespace App\Tests\Repository;

use App\Repository\LoanRepository;
use App\Tests\LibraryTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class LoanRepositoryTest extends KernelTestCase
{
    use LibraryTrait;

    private LoanRepository $loans;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->loans = static::getContainer()->get(LoanRepository::class);
    }

    public function testCountOngoingIgnoresReturnedLoans(): void
    {
        $book = $this->createBook($this->createAuthor());
        $this->createLoan($book);
        $this->createLoan($book, returned: true);
        $this->entityManager()->flush();

        $this->assertSame(1, $this->loans->countOngoingFor($book));
        $this->assertTrue($this->loans->hasOngoingLoans($book));
    }

    public function testNoOngoingLoanWhenEverythingIsReturned(): void
    {
        $book = $this->createBook($this->createAuthor());
        $this->createLoan($book, returned: true);
        $this->entityManager()->flush();

        $this->assertSame(0, $this->loans->countOngoingFor($book));
        $this->assertFalse($this->loans->hasOngoingLoans($book));
    }
}

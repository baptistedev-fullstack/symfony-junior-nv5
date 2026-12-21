<?php

namespace App\Tests\Entity;

use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Borrower;
use App\Entity\Loan;
use App\Library\Genre;
use App\Library\LoanStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;

final class LoanTest extends TestCase
{
    private function loan(): Loan
    {
        $createdAt = new DatePoint('2026-12-01 10:00 UTC');
        $book = new Book('Les Dépossédés', '9782253000013', 1974, Genre::Novel, 2, new Author('Ursula Le Guin', 1929, $createdAt), $createdAt);

        return new Loan($book, new Borrower('Léa Martin', 'lea@example.com'), $createdAt);
    }

    public function testDueDateIsTwentyOneDaysLater(): void
    {
        $loan = $this->loan();

        $this->assertSame('2026-12-22T10:00:00+00:00', $loan->getDueAt()->format(\DATE_ATOM));
    }

    public function testStatusFollowsTheClock(): void
    {
        $loan = $this->loan();

        $this->assertSame(LoanStatus::Ongoing, $loan->status(new DatePoint('2026-12-22 10:00 UTC')));
        $this->assertSame(LoanStatus::Overdue, $loan->status(new DatePoint('2026-12-22 10:01 UTC')));

        $loan->markReturned(new DatePoint('2026-12-23 09:00 UTC'));

        $this->assertSame(LoanStatus::Returned, $loan->status(new DatePoint('2026-12-30 10:00 UTC')));
        $this->assertSame('2026-12-23T09:00:00+00:00', $loan->getReturnedAt()?->format(\DATE_ATOM));
    }

    public function testReturningTwiceIsALogicError(): void
    {
        $loan = $this->loan();
        $loan->markReturned(new DatePoint('2026-12-10 10:00 UTC'));

        $this->expectException(\LogicException::class);

        $loan->markReturned(new DatePoint('2026-12-11 10:00 UTC'));
    }
}

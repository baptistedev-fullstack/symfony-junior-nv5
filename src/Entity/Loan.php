<?php

namespace App\Entity;

use App\Library\LoanStatus;
use App\Repository\LoanRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: LoanRepository::class)]
class Loan
{
    public const int LOAN_DAYS = 21;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private DatePoint $borrowedAt;

    #[ORM\Column]
    private DatePoint $dueAt;

    #[ORM\Column(nullable: true)]
    private ?DatePoint $returnedAt = null;

    public function __construct(
        // Un livre n'est supprimé que sans emprunt en cours : seuls des emprunts rendus partent avec lui.
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Book $book,
        #[ORM\Embedded(columnPrefix: 'borrower_')]
        private Borrower $borrower,
        DatePoint $borrowedAt,
    ) {
        $this->borrowedAt = $borrowedAt->setTimezone(new \DateTimeZone('UTC'));
        $this->dueAt = $this->borrowedAt->modify(\sprintf('+%d days', self::LOAN_DAYS));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBook(): Book
    {
        return $this->book;
    }

    public function getBorrower(): Borrower
    {
        return $this->borrower;
    }

    public function getBorrowedAt(): DatePoint
    {
        return $this->borrowedAt;
    }

    public function getDueAt(): DatePoint
    {
        return $this->dueAt;
    }

    public function getReturnedAt(): ?DatePoint
    {
        return $this->returnedAt;
    }

    public function markReturned(DatePoint $at): void
    {
        if (null !== $this->returnedAt) {
            throw new \LogicException('Cet emprunt est déjà rendu.');
        }

        $this->returnedAt = $at->setTimezone(new \DateTimeZone('UTC'));
    }

    public function status(DatePoint $now): LoanStatus
    {
        if (null !== $this->returnedAt) {
            return LoanStatus::Returned;
        }

        return $now > $this->dueAt ? LoanStatus::Overdue : LoanStatus::Ongoing;
    }
}

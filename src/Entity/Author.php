<?php

namespace App\Entity;

use App\Repository\AuthorRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: AuthorRepository::class)]
class Author
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['author:read', 'book:read'])]
    private ?int $id = null;

    #[ORM\Column]
    #[Groups(['author:read'])]
    private DatePoint $createdAt;

    /**
     * @var Collection<int, Book>
     */
    #[ORM\OneToMany(targetEntity: Book::class, mappedBy: 'author')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Groups(['author:item'])]
    private Collection $books;

    public function __construct(
        #[ORM\Column(length: 120)]
        #[Groups(['author:read', 'book:read'])]
        private string $name,
        #[ORM\Column(nullable: true)]
        #[Groups(['author:read'])]
        private ?int $birthYear,
        DatePoint $createdAt,
    ) {
        // Doctrine enregistre l'heure sans fuseau : on convertit une fois pour toutes en UTC.
        $this->createdAt = $createdAt->setTimezone(new \DateTimeZone('UTC'));
        $this->books = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getBirthYear(): ?int
    {
        return $this->birthYear;
    }

    public function setBirthYear(?int $birthYear): static
    {
        $this->birthYear = $birthYear;

        return $this;
    }

    public function getCreatedAt(): DatePoint
    {
        return $this->createdAt;
    }

    /**
     * @return Collection<int, Book>
     */
    public function getBooks(): Collection
    {
        return $this->books;
    }
}

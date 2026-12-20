<?php

namespace App\Entity;

use App\Library\Genre;
use App\Repository\BookRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: BookRepository::class)]
class Book
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['author:item', 'book:read'])]
    private ?int $id = null;

    #[ORM\Column]
    #[Groups(['book:read'])]
    private DatePoint $createdAt;

    public function __construct(
        #[ORM\Column(length: 200)]
        #[Groups(['author:item', 'book:read'])]
        private string $title,
        // ISBN-13 sans tiret.
        #[ORM\Column(length: 13, unique: true)]
        #[Groups(['book:read'])]
        private string $isbn,
        #[ORM\Column]
        #[Groups(['author:item', 'book:read'])]
        private int $year,
        #[ORM\Column(enumType: Genre::class)]
        #[Groups(['book:read'])]
        private Genre $genre,
        #[ORM\Column]
        #[Groups(['book:read'])]
        private int $copies,
        // Pas de onDelete: CASCADE : supprimer un auteur qui a des livres est refusé par le code, pas par la base.
        #[ORM\ManyToOne(inversedBy: 'books')]
        #[ORM\JoinColumn(nullable: false)]
        // Résumé {id, name} : seuls ces deux champs de l'auteur sont dans le groupe book:read.
        #[Groups(['book:read'])]
        private Author $author,
        DatePoint $createdAt,
    ) {
        $this->createdAt = $createdAt->setTimezone(new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getIsbn(): string
    {
        return $this->isbn;
    }

    public function setIsbn(string $isbn): static
    {
        $this->isbn = $isbn;

        return $this;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function setYear(int $year): static
    {
        $this->year = $year;

        return $this;
    }

    public function getGenre(): Genre
    {
        return $this->genre;
    }

    public function setGenre(Genre $genre): static
    {
        $this->genre = $genre;

        return $this;
    }

    public function getCopies(): int
    {
        return $this->copies;
    }

    public function setCopies(int $copies): static
    {
        $this->copies = $copies;

        return $this;
    }

    public function getAuthor(): Author
    {
        return $this->author;
    }

    public function setAuthor(Author $author): static
    {
        $this->author = $author;

        return $this;
    }

    public function getCreatedAt(): DatePoint
    {
        return $this->createdAt;
    }
}

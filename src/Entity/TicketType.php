<?php

namespace App\Entity;

use App\Repository\TicketTypeRepository;
use App\Validator\CapacityFitsVenue;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TicketTypeRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_ticket_type_event_name', columns: ['event_id', 'name'])]
#[UniqueEntity(
    fields: ['event', 'name'],
    message: 'This event already has a ticket type with that name.',
    errorPath: 'name',
)]
#[CapacityFitsVenue]
class TicketType
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    private string $name = '';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $description = null;

    /**
     * Price in the smallest currency unit (cents): integers avoid floating-point rounding errors.
     * Nullable in PHP so that an empty form field reaches the validator instead of crashing the
     * setter. The database column stays NOT NULL.
     */
    #[ORM\Column(nullable: false)]
    #[Assert\NotNull]
    #[Assert\Range(min: 0, max: 100_000_000)]
    private ?int $priceInCents = null;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 1_000_000)]
    private int $capacity = 0;

    #[ORM\ManyToOne(inversedBy: 'ticketTypes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Event $event = null;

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
        $this->name = trim($name);

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPriceInCents(): ?int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(?int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getCapacity(): int
    {
        return $this->capacity;
    }

    public function setCapacity(int $capacity): static
    {
        $this->capacity = $capacity;

        return $this;
    }

    public function getEvent(): ?Event
    {
        return $this->event;
    }

    public function setEvent(?Event $event): static
    {
        $this->event = $event;

        return $this;
    }
}

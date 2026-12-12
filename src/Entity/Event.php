<?php

namespace App\Entity;

use App\Enum\EventCategory;
use App\Enum\EventStatus;
use App\Repository\EventRepository;
use App\Validator\CapacityFitsVenue;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EventRepository::class)]
#[ORM\Index(name: 'idx_event_status_start_at', columns: ['status', 'start_at'])]
#[CapacityFitsVenue]
class Event
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 150)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 10000)]
    private string $description = '';

    /** Random generated file name only, never a path and never the client's file name. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $posterFilename = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: false)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $startAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: false)]
    #[Assert\NotNull]
    #[Assert\GreaterThan(propertyPath: 'startAt', message: 'The event must end after it starts.')]
    private ?\DateTimeImmutable $endAt = null;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: EventStatus::class)]
    private EventStatus $status = EventStatus::Draft;

    #[ORM\Column(type: Types::STRING, length: 30, nullable: false, enumType: EventCategory::class)]
    #[Assert\NotNull]
    private ?EventCategory $category = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Venue $venue = null;

    /** @var Collection<int, TicketType> */
    #[ORM\OneToMany(targetEntity: TicketType::class, mappedBy: 'event')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private Collection $ticketTypes;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->ticketTypes = new ArrayCollection();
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
        $this->title = trim($title);

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = trim($description);

        return $this;
    }

    public function getPosterFilename(): ?string
    {
        return $this->posterFilename;
    }

    public function setPosterFilename(?string $posterFilename): static
    {
        $this->posterFilename = $posterFilename;

        return $this;
    }

    public function getStartAt(): ?\DateTimeImmutable
    {
        return $this->startAt;
    }

    public function setStartAt(?\DateTimeImmutable $startAt): static
    {
        $this->startAt = $startAt;

        return $this;
    }

    public function getEndAt(): ?\DateTimeImmutable
    {
        return $this->endAt;
    }

    public function setEndAt(?\DateTimeImmutable $endAt): static
    {
        $this->endAt = $endAt;

        return $this;
    }

    public function getStatus(): EventStatus
    {
        return $this->status;
    }

    public function isPublished(): bool
    {
        return EventStatus::Published === $this->status;
    }

    public function publish(): static
    {
        if (!$this->canBePublished()) {
            throw new \LogicException('An event needs at least one ticket type before it can be published.');
        }

        $this->status = EventStatus::Published;

        return $this;
    }

    public function unpublish(): static
    {
        $this->status = EventStatus::Draft;

        return $this;
    }

    public function getCategory(): ?EventCategory
    {
        return $this->category;
    }

    public function setCategory(?EventCategory $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getVenue(): ?Venue
    {
        return $this->venue;
    }

    public function setVenue(?Venue $venue): static
    {
        $this->venue = $venue;

        return $this;
    }

    /**
     * @return Collection<int, TicketType>
     */
    public function getTicketTypes(): Collection
    {
        return $this->ticketTypes;
    }

    public function addTicketType(TicketType $ticketType): static
    {
        if (!$this->ticketTypes->contains($ticketType)) {
            $this->ticketTypes->add($ticketType);
            $ticketType->setEvent($this);
        }

        return $this;
    }

    public function hasStarted(?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return null !== $this->startAt && $this->startAt <= $now;
    }

    /**
     * The single-object version of the public visibility rule (published and not yet started).
     * Fails closed: an event without a start date is never open.
     */
    public function isOpenForReservations(?\DateTimeImmutable $now = null): bool
    {
        return EventStatus::Published === $this->status
            && null !== $this->startAt
            && !$this->hasStarted($now);
    }

    public function canBePublished(): bool
    {
        return !$this->ticketTypes->isEmpty();
    }

    /**
     * Total number of places given to ticket types, optionally ignoring one of them.
     *
     * The ignored one is compared by object identity (not by id), because a ticket type that
     * is not saved yet has no id.
     */
    public function getAllocatedCapacity(?TicketType $except = null): int
    {
        $total = 0;
        foreach ($this->ticketTypes as $ticketType) {
            if ($ticketType !== $except) {
                $total += $ticketType->getCapacity();
            }
        }

        return $total;
    }
}

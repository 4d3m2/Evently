<?php

namespace App\Entity;

use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_reservation_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_reservation_ticket_type_status', columns: ['ticket_type_id', 'status'])]
class Reservation
{
    public const MAX_QUANTITY = 10;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Public, random and non-guessable: this, not the numeric id, appears in URLs. */
    #[ORM\Column(length: 16)]
    private string $reference;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Range(min: 1, max: self::MAX_QUANTITY)]
    private int $quantity;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: ReservationStatus::class)]
    private ReservationStatus $status = ReservationStatus::Confirmed;

    /** Snapshot of the ticket price when the reservation was made. */
    #[ORM\Column]
    private int $unitPriceInCents;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private TicketType $ticketType;

    public function __construct(User $user, TicketType $ticketType, int $quantity)
    {
        $this->user = $user;
        $this->ticketType = $ticketType;
        $this->quantity = $quantity;
        $this->unitPriceInCents = $ticketType->getPriceInCents()
            ?? throw new \LogicException('Cannot reserve a ticket type that has no price.');
        $this->reference = strtoupper(bin2hex(random_bytes(8)));
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    /** Easier to read aloud or copy from a ticket: A1B2-C3D4-E5F6-A7B8. */
    public function getFormattedReference(): string
    {
        return implode('-', str_split($this->reference, 4));
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function isCancelled(): bool
    {
        return ReservationStatus::Cancelled === $this->status;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getTotalPriceInCents(): int
    {
        return $this->quantity * $this->unitPriceInCents;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTicketType(): TicketType
    {
        return $this->ticketType;
    }

    public function cancel(?\DateTimeImmutable $now = null): static
    {
        if ($this->isCancelled()) {
            throw new \LogicException('This reservation is already cancelled.');
        }

        $this->status = ReservationStatus::Cancelled;
        $this->cancelledAt = $now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this;
    }
}

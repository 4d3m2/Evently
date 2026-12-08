<?php

namespace App\Dto;

use App\Enum\EventCategory;
use App\Enum\EventSort;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The search options of the public event list, exactly as the visitor submitted them.
 *
 * Every property is nullable: an empty or tampered field reaches the validator and is reported
 * instead of crashing a strictly typed setter (the lesson of the empty-category bug).
 */
class EventFilter
{
    #[Assert\Length(max: 100, maxMessage: 'The search text can be at most {{ limit }} characters long.')]
    public ?string $q = null;

    public ?EventCategory $category = null;

    public ?string $city = null;

    /** Events starting on or after this day (midnight in the display time zone). */
    public ?\DateTimeImmutable $from = null;

    /** Events starting on or before this day (the whole day counts). */
    public ?\DateTimeImmutable $to = null;

    public ?EventSort $sort = null;

    public function effectiveSort(): EventSort
    {
        return $this->sort ?? EventSort::SoonestFirst;
    }

    #[Assert\Callback]
    public function validateDateRange(ExecutionContextInterface $context): void
    {
        if (null !== $this->from && null !== $this->to && $this->to < $this->from) {
            $context->buildViolation('The end date must not be before the start date.')
                ->atPath('to')
                ->addViolation();
        }
    }
}

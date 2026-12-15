<?php

namespace App\Form;

use App\Dto\ReservationAdminFilter;
use App\Entity\Event;
use App\Enum\ReservationStatus;
use App\Repository\EventRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A GET form (searching changes nothing, so no CSRF token). The event can only be one of the events
 * listed here: the submitted text is compared with this list in PHP and never reaches the database.
 */
class ReservationAdminFilterType extends AbstractType
{
    /** The choice list holds the most recent events only: a limit of this admin screen. */
    private const MAX_EVENTS = 500;

    public function __construct(private readonly EventRepository $events)
    {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $events = $this->events->findBy([], ['startAt' => 'DESC', 'id' => 'DESC'], self::MAX_EVENTS);

        $builder
            ->add('event', ChoiceType::class, [
                'required' => false,
                'label' => 'Event',
                'placeholder' => 'All events',
                'choices' => $events,
                // The placeholder row calls this with null.
                'choice_value' => static fn (?Event $event): string => null === $event ? '' : (string) $event->getId(),
                'choice_label' => static fn (Event $event): string => \sprintf('%s (%s)', $event->getTitle(), $event->getStartAt()?->format('Y-m-d') ?? 'no date'),
            ])
            ->add('status', EnumType::class, [
                'class' => ReservationStatus::class,
                'required' => false,
                'label' => 'Status',
                'placeholder' => 'All statuses',
                'choice_label' => static fn (ReservationStatus $status): string => $status->name,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ReservationAdminFilter::class,
            'method' => 'GET',
            'csrf_protection' => false,
            // The URL also carries "page", which is not a filter field.
            'allow_extra_fields' => true,
        ]);
    }
}

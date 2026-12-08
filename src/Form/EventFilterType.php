<?php

namespace App\Form;

use App\Dto\EventFilter;
use App\Enum\EventCategory;
use App\Enum\EventSort;
use App\Repository\EventRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A GET form: searching changes nothing on the server, so there is no CSRF token, and the
 * options live in the URL (shareable and bookmarkable).
 */
class EventFilterType extends AbstractType
{
    public function __construct(
        private readonly EventRepository $events,
        private readonly ClockInterface $clock,
        #[Autowire('%app.display_timezone%')]
        private readonly string $displayTimezone,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Only cities that currently have visible events can be chosen. Any other value is rejected.
        $cities = $this->events->findCitiesWithUpcomingEvents($this->clock->now()->setTimezone(new \DateTimeZone('UTC')));

        // Days are read in the display time zone (the one the admin used to enter the times).
        $dateOptions = [
            'required' => false,
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'model_timezone' => $this->displayTimezone,
            'view_timezone' => $this->displayTimezone,
        ];

        $builder
            ->add('q', SearchType::class, [
                'required' => false,
                'label' => 'Search',
                // maxlength is a convenience only. The server validates the length.
                'attr' => ['placeholder' => 'Title or description', 'maxlength' => 100, 'autocomplete' => 'off'],
            ])
            ->add('category', EnumType::class, [
                'class' => EventCategory::class,
                'required' => false,
                'placeholder' => 'All categories',
                'choice_label' => static fn (EventCategory $category): string => $category->label(),
            ])
            ->add('city', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'All cities',
                'choices' => array_combine($cities, $cities),
            ])
            ->add('from', DateType::class, $dateOptions + ['label' => 'From'])
            ->add('to', DateType::class, $dateOptions + ['label' => 'To'])
            ->add('sort', EnumType::class, [
                'class' => EventSort::class,
                'required' => false,
                'placeholder' => false,
                'label' => 'Sort by',
                'choice_label' => static fn (EventSort $sort): string => $sort->label(),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EventFilter::class,
            'method' => 'GET',
            'csrf_protection' => false,
            // The URL also carries "page", which is not a filter field.
            'allow_extra_fields' => true,
        ]);
    }
}

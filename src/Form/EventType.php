<?php

namespace App\Form;

use App\Entity\Event;
use App\Entity\Venue;
use App\Enum\EventCategory;
use App\Repository\VenueRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * "status" is deliberately NOT a field: it only changes through the publish/unpublish actions.
 * The poster is added in a later step.
 */
class EventType extends AbstractType
{
    public function __construct(
        #[Autowire('%app.display_timezone%')]
        private readonly string $displayTimezone,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // The database stores UTC. The admin types and sees times in the display time zone.
        $dateOptions = [
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'model_timezone' => 'UTC',
            'view_timezone' => $this->displayTimezone,
            'help' => \sprintf('Time zone: %s', $this->displayTimezone),
        ];

        $builder
            ->add('title', TextType::class, ['empty_data' => ''])
            ->add('description', TextareaType::class, [
                'empty_data' => '',
                'attr' => ['rows' => 6],
            ])
            ->add('category', EnumType::class, [
                'class' => EventCategory::class,
                'placeholder' => 'Choose a category',
                'choice_label' => static fn (EventCategory $category): string => $category->label(),
            ])
            ->add('venue', EntityType::class, [
                'class' => Venue::class,
                'choice_label' => static fn (Venue $venue): string => \sprintf('%s (%s)', $venue->getName(), $venue->getCity()),
                'placeholder' => 'Choose a venue',
                'query_builder' => static fn (VenueRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('v')
                    ->orderBy('v.name', 'ASC'),
            ])
            ->add('startAt', DateTimeType::class, $dateOptions + ['label' => 'Starts at'])
            ->add('endAt', DateTimeType::class, $dateOptions + ['label' => 'Ends at'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Event::class]);
    }
}

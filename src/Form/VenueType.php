<?php

namespace App\Form;

use App\Entity\Venue;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class VenueType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // empty_data: the entity setters are strictly typed and would reject null, so an empty
        // field becomes '' (or 0) and the validator reports it with a readable message instead.
        $builder
            ->add('name', TextType::class, ['empty_data' => ''])
            ->add('address', TextType::class, ['empty_data' => ''])
            ->add('city', TextType::class, ['empty_data' => ''])
            ->add('capacity', IntegerType::class, [
                'empty_data' => '0',
                'help' => 'Maximum number of attendees.',
            ])
            ->add('description', TextareaType::class, [
                'required' => false,
                'attr' => ['rows' => 4],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Venue::class]);
    }
}

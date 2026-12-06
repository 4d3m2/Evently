<?php

namespace App\Form;

use App\Entity\TicketType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The event is NOT a field: it is set by the controller from the URL, so a request can never
 * move a ticket type to another event.
 */
class TicketTypeType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'empty_data' => '',
                'help' => 'For example Standard, VIP or Student.',
            ])
            ->add('description', TextType::class, ['required' => false])
            // The entity stores cents. divisor 100 shows 49.90 and saves 4990.
            ->add('priceInCents', MoneyType::class, [
                'label' => 'Price',
                'divisor' => 100,
                'currency' => false,
                'html5' => true,
                'help' => 'Enter 0 for a free ticket.',
            ])
            // An empty field becomes 0, which the Range constraint rejects with a readable message.
            ->add('capacity', IntegerType::class, [
                'empty_data' => '0',
                'help' => 'Number of places for this ticket type.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => TicketType::class]);
    }
}

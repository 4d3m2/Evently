<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;

/**
 * Only the fields declared here can be submitted. Roles, activation status and the
 * password hash are deliberately NOT part of this form (protection against mass assignment).
 */
class RegistrationFormType extends AbstractType
{
    public function __construct(
        #[Autowire('%app.check_breached_passwords%')]
        private readonly bool $checkBreachedPasswords,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $passwordConstraints = [
            new NotBlank(message: 'Please choose a password.'),
            new Length(
                min: 12,
                max: 4096,
                minMessage: 'Your password must be at least {{ limit }} characters long.',
            ),
        ];
        if ($this->checkBreachedPasswords) {
            $passwordConstraints[] = new NotCompromisedPassword(skipOnError: true);
        }

        $builder
            ->add('fullName', TextType::class, [
                'label' => 'Full name',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'name'],
            ])
            ->add('email', EmailType::class, [
                'empty_data' => '',
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'invalid_message' => 'The password fields must match.',
                'first_options' => [
                    'label' => 'Password',
                    'help' => 'At least 12 characters. A long phrase works better than a short complicated password.',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'second_options' => [
                    'label' => 'Repeat password',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'constraints' => $passwordConstraints,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }
}

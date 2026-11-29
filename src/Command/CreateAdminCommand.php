<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Create an administrator account (the only way to obtain ROLE_ADMIN)',
)]
class CreateAdminCommand extends Command
{
    private const MIN_PASSWORD_LENGTH = 12;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ValidatorInterface $validator,
        #[Autowire(service: 'monolog.logger.security')]
        private readonly LoggerInterface $securityLogger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email address of the administrator')
            ->addArgument('full-name', InputArgument::REQUIRED, 'Full name of the administrator')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$input->isInteractive()) {
            $io->error('Run this command interactively: the password is never accepted as an argument, so it cannot end up in your shell history.');

            return Command::FAILURE;
        }

        $email = $input->getArgument('email');
        $fullName = $input->getArgument('full-name');
        \assert(\is_string($email) && \is_string($fullName));

        $user = (new User())
            ->setEmail($email)
            ->setFullName($fullName)
            ->setRoles(['ROLE_ADMIN']);

        $violations = $this->validator->validate($user);
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error((string) $violation->getMessage());
            }

            return Command::FAILURE;
        }

        $password = $io->askHidden('Password (at least '.self::MIN_PASSWORD_LENGTH.' characters)', static function (?string $value): string {
            if (null === $value || mb_strlen($value) < self::MIN_PASSWORD_LENGTH) {
                throw new \RuntimeException('The password must be at least '.self::MIN_PASSWORD_LENGTH.' characters long.');
            }

            return $value;
        });
        $confirmation = $io->askHidden('Repeat the password');

        if ($password !== $confirmation) {
            $io->error('The passwords do not match.');

            return Command::FAILURE;
        }
        \assert(\is_string($password));

        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->securityLogger->info('Administrator account created', ['user_id' => $user->getId()]);
        $io->success(\sprintf('Administrator %s created.', $user->getEmail()));

        return Command::SUCCESS;
    }
}

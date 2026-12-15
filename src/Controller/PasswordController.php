<?php

namespace App\Controller;

use App\Dto\PasswordChangeData;
use App\Entity\User;
use App\Form\PasswordChangeType;
use App\Util\RateLimit;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class PasswordController extends AbstractController
{
    public function __construct(
        #[Autowire(service: 'monolog.logger.security')]
        private readonly LoggerInterface $securityLogger,
        #[Autowire(service: 'limiter.password_change')]
        private readonly RateLimiterFactory $passwordChangeLimiter,
    ) {
    }

    #[Route('/profile/password', name: 'app_profile_password', methods: ['GET', 'POST'])]
    public function change(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        Security $security,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        // Only submissions count, and this runs before any password is checked or hashed.
        if ($request->isMethod('POST')) {
            RateLimit::consumeOrFail($this->passwordChangeLimiter, (string) $user->getId());
        }

        $data = new PasswordChangeData();
        $form = $this->createForm(PasswordChangeType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $newPassword = $data->newPassword;
            \assert(\is_string($newPassword));

            $user->setPassword($passwordHasher->hashPassword($user, $newPassword));
            $entityManager->flush();
            $this->securityLogger->info('password.changed', ['user_id' => $user->getId()]);

            // The changed hash already ends every session of this account (User::isEqualTo).
            // Ending this one explicitly does not depend on that check, and says why.
            $security->logout(false);
            $this->addFlash('success', 'Your password has been changed. Please log in again with the new one.');

            return $this->redirectToRoute('app_login');
        }

        if ($form->isSubmitted() && $form->get('currentPassword')->getErrors()->count() > 0) {
            $this->securityLogger->warning('password.change_wrong_current', ['user_id' => $user->getId()]);
        }

        return $this->render('profile/password.html.twig', ['form' => $form]);
    }
}

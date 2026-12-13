<?php

namespace App\Controller;

use App\Dto\ProfileData;
use App\Entity\User;
use App\Form\ProfileType;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class ProfileController extends AbstractController
{
    #[Route('/profile', name: 'app_profile', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $entityManager, ReservationRepository $reservations, LoggerInterface $logger): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        // The form edits a copy (see ProfileData), so an invalid submission never touches $user.
        $data = new ProfileData();
        $data->fullName = $user->getFullName();
        $form = $this->createForm(ProfileType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setFullName($data->fullName);
            $entityManager->flush();

            // Identifier only, never the name itself.
            $logger->info('Profile updated', ['user_id' => $user->getId()]);
            $this->addFlash('success', 'Your profile has been updated.');

            return $this->redirectToRoute('app_profile');
        }

        return $this->render('profile/index.html.twig', [
            'form' => $form,
            'reservationCount' => $reservations->countForUser($user),
        ]);
    }
}

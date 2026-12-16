<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Util\CsrfInput;
use App\Util\PageNumber;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Registered clients. Accounts can be deactivated and reactivated, nothing more: roles can only
 * be granted through the console command, and accounts with reservations cannot be deleted.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/clients')]
class ClientController extends AbstractController
{
    private const PER_PAGE = 10;

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    #[Route('', name: 'admin_client_index', methods: ['GET'])]
    public function index(Request $request, UserRepository $users): Response
    {
        $page = PageNumber::fromRequest($request);
        $paginator = $users->paginate($page, self::PER_PAGE);

        return $this->render('admin/client/index.html.twig', [
            'clients' => $paginator,
            'page' => $page,
            'pages' => max(1, (int) ceil(\count($paginator) / self::PER_PAGE)),
        ]);
    }

    #[Route('/{id}/deactivate', name: 'admin_client_deactivate', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function deactivate(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        $this->assertValidCsrfToken($request, 'deactivate_client_'.$user->getId());

        // This also protects the administrator's own account, so nobody can lock themselves out.
        if (\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $this->addFlash('error', 'Administrator accounts cannot be deactivated from the web interface.');

            return $this->redirectToRoute('admin_client_index');
        }

        $user->setActive(false);
        $entityManager->flush();

        $this->audit('Client deactivated', $user);
        $this->addFlash('success', 'Account deactivated: the user can no longer log in, and any open session ends at their next request.');

        return $this->redirectToRoute('admin_client_index');
    }

    #[Route('/{id}/activate', name: 'admin_client_activate', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function activate(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        $this->assertValidCsrfToken($request, 'activate_client_'.$user->getId());

        $user->setActive(true);
        $entityManager->flush();

        $this->audit('Client reactivated', $user);
        $this->addFlash('success', 'Account reactivated: the user can log in again.');

        return $this->redirectToRoute('admin_client_index');
    }

    private function assertValidCsrfToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, CsrfInput::token($request))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /** Audit trail: who did what to which account. Identifiers only, never personal data. */
    private function audit(string $message, User $client): void
    {
        $admin = $this->getUser();

        $this->logger->info($message, [
            'client_id' => $client->getId(),
            'admin_id' => $admin instanceof User ? $admin->getId() : null,
        ]);
    }
}

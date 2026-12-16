<?php

namespace App\Controller\Admin;

use App\Entity\Venue;
use App\Form\VenueType;
use App\Repository\EventRepository;
use App\Repository\VenueRepository;
use App\Util\CsrfInput;
use App\Util\PageNumber;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/venues')]
class VenueController extends AbstractController
{
    private const PER_PAGE = 10;

    #[Route('', name: 'admin_venue_index', methods: ['GET'])]
    public function index(Request $request, VenueRepository $venues): Response
    {
        $page = PageNumber::fromRequest($request);
        $paginator = $venues->paginate($page, self::PER_PAGE);

        return $this->render('admin/venue/index.html.twig', [
            'venues' => $paginator,
            'page' => $page,
            'pages' => max(1, (int) ceil(\count($paginator) / self::PER_PAGE)),
        ]);
    }

    #[Route('/new', name: 'admin_venue_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $venue = new Venue();
        $form = $this->createForm(VenueType::class, $venue);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($venue);
            $entityManager->flush();

            $this->addFlash('success', 'Venue created.');

            return $this->redirectToRoute('admin_venue_index');
        }

        return $this->render('admin/venue/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/edit', name: 'admin_venue_edit', requirements: ['id' => '\d{1,9}'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Venue $venue, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(VenueType::class, $venue);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Venue updated.');

            return $this->redirectToRoute('admin_venue_index');
        }

        return $this->render('admin/venue/edit.html.twig', ['venue' => $venue, 'form' => $form]);
    }

    /** POST only: a destructive action must never be reachable through a link (GET). */
    #[Route('/{id}/delete', name: 'admin_venue_delete', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function delete(
        Request $request,
        Venue $venue,
        EventRepository $events,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isCsrfTokenValid('delete_venue_'.$venue->getId(), CsrfInput::token($request))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        // Friendly pre-check for the user. The database RESTRICT rule remains the real guarantee.
        if ($events->count(['venue' => $venue]) > 0) {
            $this->addFlash('error', 'This venue hosts events and cannot be deleted. Move or delete those events first.');

            return $this->redirectToRoute('admin_venue_edit', ['id' => $venue->getId()]);
        }

        try {
            $entityManager->remove($venue);
            $entityManager->flush();
        } catch (ForeignKeyConstraintViolationException) {
            // An event was attached between the check above and the delete.
            $this->addFlash('error', 'This venue is still in use and cannot be deleted.');

            return $this->redirectToRoute('admin_venue_index');
        }

        $this->addFlash('success', 'Venue deleted.');

        return $this->redirectToRoute('admin_venue_index');
    }
}

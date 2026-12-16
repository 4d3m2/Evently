<?php

namespace App\Controller\Admin;

use App\Entity\Event;
use App\Entity\User;
use App\Form\EventType;
use App\Repository\EventRepository;
use App\Repository\ReservationRepository;
use App\Service\PosterStorage;
use App\Util\CsrfInput;
use App\Util\PageNumber;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/events')]
class EventController extends AbstractController
{
    private const PER_PAGE = 10;

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly PosterStorage $posters,
    ) {
    }

    #[Route('', name: 'admin_event_index', methods: ['GET'])]
    public function index(Request $request, EventRepository $events): Response
    {
        $page = PageNumber::fromRequest($request);
        $paginator = $events->paginateForAdmin($page, self::PER_PAGE);

        return $this->render('admin/event/index.html.twig', [
            'events' => $paginator,
            'page' => $page,
            'pages' => max(1, (int) ceil(\count($paginator) / self::PER_PAGE)),
        ]);
    }

    #[Route('/new', name: 'admin_event_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $event = new Event();
        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // The file is stored only after ALL validation passed, so a rejected form leaves nothing behind.
            $newPoster = $this->storeUploadedPoster($form);
            $event->setPosterFilename($newPoster);

            try {
                $entityManager->persist($event);
                $entityManager->flush();
            } catch (\Throwable $exception) {
                $this->posters->delete($newPoster);

                throw $exception;
            }

            $this->audit('Event created', $event->getId());
            $this->addFlash('success', 'Event created as a draft.');

            return $this->redirectToRoute('admin_event_index');
        }

        return $this->render('admin/event/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/edit', name: 'admin_event_edit', requirements: ['id' => '\d{1,9}'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Event $event, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $oldPoster = $event->getPosterFilename();
            $newPoster = $this->storeUploadedPoster($form);

            if (null !== $newPoster) {
                $event->setPosterFilename($newPoster);
            } elseif ($form->has('removePoster') && true === $form->get('removePoster')->getData()) {
                $event->setPosterFilename(null);
            }

            try {
                $entityManager->flush();
            } catch (\Throwable $exception) {
                $this->posters->delete($newPoster);

                throw $exception;
            }

            // The database no longer references the old file, so it is safe to remove it now.
            if (null !== $oldPoster && $oldPoster !== $event->getPosterFilename()) {
                $this->posters->delete($oldPoster);
            }

            $this->audit('Event updated', $event->getId());
            $this->addFlash('success', 'Event updated.');

            return $this->redirectToRoute('admin_event_index');
        }

        return $this->render('admin/event/edit.html.twig', ['event' => $event, 'form' => $form]);
    }

    #[Route('/{id}/publish', name: 'admin_event_publish', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function publish(Request $request, Event $event, EntityManagerInterface $entityManager): Response
    {
        $this->assertValidCsrfToken($request, 'publish_event_'.$event->getId());

        if (!$event->canBePublished()) {
            $this->addFlash('error', 'Add at least one ticket type before publishing this event.');

            return $this->redirectToRoute('admin_event_edit', ['id' => $event->getId()]);
        }

        $event->publish();
        $entityManager->flush();

        $this->audit('Event published', $event->getId());
        $this->addFlash('success', 'Event published: it is now visible to visitors.');

        return $this->redirectToRoute('admin_event_edit', ['id' => $event->getId()]);
    }

    #[Route('/{id}/unpublish', name: 'admin_event_unpublish', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function unpublish(Request $request, Event $event, EntityManagerInterface $entityManager): Response
    {
        $this->assertValidCsrfToken($request, 'unpublish_event_'.$event->getId());

        $event->unpublish();
        $entityManager->flush();

        $this->audit('Event unpublished', $event->getId());
        $this->addFlash('success', 'Event unpublished: it is no longer visible to visitors.');

        return $this->redirectToRoute('admin_event_edit', ['id' => $event->getId()]);
    }

    #[Route('/{id}/delete', name: 'admin_event_delete', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function delete(
        Request $request,
        Event $event,
        ReservationRepository $reservations,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->assertValidCsrfToken($request, 'delete_event_'.$event->getId());
        $eventId = $event->getId();
        $posterFilename = $event->getPosterFilename();

        // Friendly pre-check. The RESTRICT rule on reservations remains the real guarantee.
        if ($reservations->countForEvent($event) > 0) {
            $this->addFlash('error', 'This event has reservations and cannot be deleted. Unpublish it instead.');

            return $this->redirectToRoute('admin_event_edit', ['id' => $eventId]);
        }

        try {
            $entityManager->remove($event);
            $entityManager->flush();
        } catch (ForeignKeyConstraintViolationException) {
            // A reservation appeared between the check above and the delete.
            $this->addFlash('error', 'This event has reservations and cannot be deleted. Unpublish it instead.');

            return $this->redirectToRoute('admin_event_index');
        }

        $this->posters->delete($posterFilename);
        $this->audit('Event deleted', $eventId);
        $this->addFlash('success', 'Event deleted.');

        return $this->redirectToRoute('admin_event_index');
    }

    private function storeUploadedPoster(FormInterface $form): ?string
    {
        $upload = $form->get('poster')->getData();

        return $upload instanceof UploadedFile ? $this->posters->store($upload) : null;
    }

    private function assertValidCsrfToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, CsrfInput::token($request))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /** Audit trail: who did what to which event. Identifiers only, never content. */
    private function audit(string $message, ?int $eventId): void
    {
        $admin = $this->getUser();

        $this->logger->info($message, [
            'event_id' => $eventId,
            'admin_id' => $admin instanceof User ? $admin->getId() : null,
        ]);
    }
}

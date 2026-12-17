<?php

namespace App\Controller\Admin;

use App\Entity\Event;
use App\Entity\TicketType;
use App\Entity\User;
use App\Exception\CapacityBelowSoldException;
use App\Form\TicketTypeType;
use App\Repository\ReservationRepository;
use App\Service\TicketTypeService;
use App\Util\CsrfInput;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class TicketTypeController extends AbstractController
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    #[Route('/admin/events/{id}/ticket-types/new', name: 'admin_ticket_type_new', requirements: ['id' => '\d{1,9}'], methods: ['GET', 'POST'])]
    public function new(Request $request, Event $event, EntityManagerInterface $entityManager): Response
    {
        $ticketType = (new TicketType())->setEvent($event);
        $form = $this->createForm(TicketTypeType::class, $ticketType);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($ticketType);
            $entityManager->flush();

            $this->audit('Ticket type created', $event, $ticketType->getId());
            $this->addFlash('success', 'Ticket type added.');

            return $this->redirectToRoute('admin_event_edit', ['id' => $event->getId()]);
        }

        return $this->render('admin/ticket_type/new.html.twig', ['event' => $event, 'form' => $form]);
    }

    #[Route('/admin/ticket-types/{id}/edit', name: 'admin_ticket_type_edit', requirements: ['id' => '\d{1,9}'], methods: ['GET', 'POST'])]
    public function edit(Request $request, TicketType $ticketType, TicketTypeService $ticketTypes): Response
    {
        $event = $this->eventOf($ticketType);
        $form = $this->createForm(TicketTypeType::class, $ticketType);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $ticketTypes->saveEdited($ticketType);

                $this->audit('Ticket type updated', $event, $ticketType->getId());
                $this->addFlash('success', 'Ticket type updated.');

                return $this->redirectToRoute('admin_event_edit', ['id' => $event->getId()]);
            } catch (CapacityBelowSoldException $exception) {
                // Added after isValid(): the form is now invalid, so render() answers 422.
                $form->get('capacity')->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/ticket_type/edit.html.twig', [
            'ticketType' => $ticketType,
            'event' => $event,
            'form' => $form,
        ]);
    }

    #[Route('/admin/ticket-types/{id}/delete', name: 'admin_ticket_type_delete', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function delete(
        Request $request,
        TicketType $ticketType,
        ReservationRepository $reservations,
        EntityManagerInterface $entityManager,
    ): Response {
        $ticketTypeId = $ticketType->getId();
        if (!$this->isCsrfTokenValid('delete_ticket_type_'.$ticketTypeId, CsrfInput::token($request))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $event = $this->eventOf($ticketType);

        // Friendly pre-checks. The RESTRICT rule on reservations remains the real guarantee.
        if ($reservations->count(['ticketType' => $ticketType]) > 0) {
            $this->addFlash('error', 'This ticket type has reservations and cannot be deleted.');

            return $this->redirectToRoute('admin_event_edit', ['id' => $event->getId()]);
        }

        if ($event->isPublished() && $event->getTicketTypes()->count() <= 1) {
            $this->addFlash('error', 'A published event needs at least one ticket type. Unpublish the event first.');

            return $this->redirectToRoute('admin_event_edit', ['id' => $event->getId()]);
        }

        try {
            $entityManager->remove($ticketType);
            $entityManager->flush();
        } catch (ForeignKeyConstraintViolationException) {
            // A reservation appeared between the check above and the delete.
            $this->addFlash('error', 'This ticket type has reservations and cannot be deleted.');

            return $this->redirectToRoute('admin_event_edit', ['id' => $event->getId()]);
        }

        $this->audit('Ticket type deleted', $event, $ticketTypeId);
        $this->addFlash('success', 'Ticket type deleted.');

        return $this->redirectToRoute('admin_event_edit', ['id' => $event->getId()]);
    }

    private function eventOf(TicketType $ticketType): Event
    {
        return $ticketType->getEvent() ?? throw new \LogicException('A saved ticket type always belongs to an event.');
    }

    /** Audit trail: who did what to which ticket type. Identifiers only, never content. */
    private function audit(string $message, Event $event, ?int $ticketTypeId): void
    {
        $admin = $this->getUser();

        $this->logger->info($message, [
            'event_id' => $event->getId(),
            'ticket_type_id' => $ticketTypeId,
            'admin_id' => $admin instanceof User ? $admin->getId() : null,
        ]);
    }
}

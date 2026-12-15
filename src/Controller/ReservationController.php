<?php

namespace App\Controller;

use App\Entity\User;
use App\Exception\ReservationRejectedException;
use App\Repository\EventRepository;
use App\Repository\ReservationRepository;
use App\Security\ReservationVoter;
use App\Service\ReservationService;
use App\Util\RateLimit;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class ReservationController extends AbstractController
{
    #[Route('/events/{id}/reserve', name: 'app_event_reserve', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function reserve(
        int $id,
        Request $request,
        EventRepository $events,
        ReservationService $reservations,
        ClockInterface $clock,
        #[Autowire(service: 'limiter.reservation')]
        RateLimiterFactory $reservationLimiter,
        #[Autowire(service: 'monolog.logger.security')]
        LoggerInterface $securityLogger,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        RateLimit::consumeOrFail($reservationLimiter, (string) $user->getId());

        // Drafts and unknown events: the same plain 404 as the public page. Checked before the
        // CSRF token, so a forged request cannot tell a draft from a missing event.
        $event = $events->findOneWithDetails($id);
        if (null === $event || !$event->isPublished()) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('reserve_'.$id, self::stringInput($request, '_token') ?? '')) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        // The ticket type must be one of THIS event's ticket types: never trust a bare id.
        $ticketType = null;
        $ticketTypeId = self::integerInput($request, 'ticket_type');
        if (null !== $ticketTypeId) {
            foreach ($event->getTicketTypes() as $candidate) {
                if ($candidate->getId() === $ticketTypeId) {
                    $ticketType = $candidate;
                    break;
                }
            }
        }
        $quantity = self::integerInput($request, 'quantity');

        if (null === $ticketType || null === $quantity) {
            $securityLogger->notice('reservation.invalid_input', ['user_id' => $user->getId(), 'event_id' => $id]);
            $this->addFlash('error', 'Please choose a ticket type and a quantity.');

            return $this->redirectToRoute('app_event_show', ['id' => $id]);
        }

        try {
            $reservation = $reservations->reserve($user, $ticketType, $quantity, $clock->now()->setTimezone(new \DateTimeZone('UTC')));
        } catch (ReservationRejectedException $exception) {
            $securityLogger->info('reservation.rejected', [
                'user_id' => $user->getId(),
                'ticket_type_id' => $ticketType->getId(),
                'reason' => $exception->reason->value,
            ]);
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('app_event_show', ['id' => $id]);
        }

        $securityLogger->info('reservation.created', [
            'user_id' => $user->getId(),
            'reservation_id' => $reservation->getId(),
            'ticket_type_id' => $ticketType->getId(),
            'quantity' => $quantity,
        ]);
        $this->addFlash('success', sprintf(
            'Reservation confirmed: %d × %s. Your reference is %s.',
            $quantity,
            $ticketType->getName(),
            $reservation->getFormattedReference(),
        ));

        return $this->redirectToRoute('app_event_show', ['id' => $id]);
    }

    #[Route('/reservations', name: 'app_reservation_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(ReservationRepository $reservations, ClockInterface $clock): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('reservation/index.html.twig', [
            'reservations' => $reservations->findForUser($user),
            'now' => $clock->now()->setTimezone(new \DateTimeZone('UTC')),
        ]);
    }

    /** The URL carries the random reference, never the numeric id. */
    #[Route('/reservations/{reference}/cancel', name: 'app_reservation_cancel', requirements: ['reference' => '[0-9A-F]{16}'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function cancel(
        string $reference,
        Request $request,
        ReservationRepository $reservations,
        ReservationService $service,
        ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.security')]
        LoggerInterface $securityLogger,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $reservation = $reservations->findOneBy(['reference' => $reference]);
        if (null === $reservation) {
            throw $this->createNotFoundException();
        }

        if (!$this->isGranted(ReservationVoter::CANCEL, $reservation)) {
            $securityLogger->warning('reservation.cancel_denied', ['user_id' => $user->getId(), 'reservation_id' => $reservation->getId()]);
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('cancel_'.$reference, self::stringInput($request, '_token') ?? '')) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $service->cancel($reservation, $clock->now()->setTimezone(new \DateTimeZone('UTC')));
        } catch (ReservationRejectedException $exception) {
            $securityLogger->info('reservation.cancel_rejected', ['user_id' => $user->getId(), 'reservation_id' => $reservation->getId(), 'reason' => $exception->reason->value]);
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('app_reservation_index');
        }

        $securityLogger->info('reservation.cancelled', ['user_id' => $user->getId(), 'reservation_id' => $reservation->getId()]);
        $this->addFlash('success', sprintf('Reservation %s has been cancelled.', $reservation->getFormattedReference()));

        return $this->redirectToRoute('app_reservation_index');
    }

    /** A string field, or null when absent or not a string (for example quantity[]=1). Never throws. */
    private static function stringInput(Request $request, string $key): ?string
    {
        $value = $request->request->all()[$key] ?? null;

        return \is_string($value) ? $value : null;
    }

    /** An integer field, or null when absent, malformed or beyond the integer range. Never throws. */
    private static function integerInput(Request $request, string $key): ?int
    {
        $value = self::stringInput($request, $key);
        if (null === $value) {
            return null;
        }

        $int = filter_var($value, \FILTER_VALIDATE_INT);

        return false === $int ? null : $int;
    }
}

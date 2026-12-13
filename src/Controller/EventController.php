<?php

namespace App\Controller;

use App\Dto\EventFilter;
use App\Dto\TicketTypeAvailability;
use App\Entity\Reservation;
use App\Form\EventFilterType;
use App\Repository\EventRepository;
use App\Repository\ReservationRepository;
use App\Util\PageNumber;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class EventController extends AbstractController
{
    private const PER_PAGE = 9;

    #[Route('/events', name: 'app_event_index', methods: ['GET'])]
    public function index(
        Request $request,
        FormFactoryInterface $formFactory,
        EventRepository $events,
        ClockInterface $clock,
    ): Response {
        $now = $clock->now()->setTimezone(new \DateTimeZone('UTC'));

        // The empty name keeps the URL clean: /events?q=summit&category=workshop
        $filter = new EventFilter();
        $form = $formFactory->createNamed('', EventFilterType::class, $filter);
        $form->handleRequest($request);

        // Invalid options are reported to the visitor and ignored: the page still works, unfiltered.
        $effectiveFilter = $form->isSubmitted() && !$form->isValid() ? new EventFilter() : $filter;

        $page = PageNumber::fromRequest($request);
        $paginator = $events->paginatePublic($effectiveFilter, $now, $page, self::PER_PAGE);
        $total = \count($paginator);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));

        if ($page > $pages) {
            $page = $pages;
            $paginator = $events->paginatePublic($effectiveFilter, $now, $page, self::PER_PAGE);
        }

        return $this->render('event/index.html.twig', [
            // createView(): a search is a GET that always shows results, so an invalid option is a
            // notice on a normal page (200). Passing the form itself would make Symfony answer 422.
            'form' => $form->createView(),
            'events' => $paginator,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /** {id} has at most 9 digits: anything longer cannot exist and must not reach the database. */
    #[Route('/events/{id}', name: 'app_event_show', requirements: ['id' => '\d{1,9}'], methods: ['GET'])]
    public function show(
        int $id,
        EventRepository $events,
        ReservationRepository $reservations,
        ClockInterface $clock,
    ): Response {
        $event = $events->findOneWithDetails($id);

        // A draft and an event that does not exist must look identical to a visitor: a plain 404.
        // A 403 would confirm that the draft exists. Administrators may preview drafts.
        if (null === $event || (!$event->isPublished() && !$this->isGranted('ROLE_ADMIN'))) {
            throw $this->createNotFoundException();
        }

        $taken = $reservations->confirmedQuantityByTicketType($event);
        $availability = [];
        foreach ($event->getTicketTypes() as $ticketType) {
            $availability[] = new TicketTypeAvailability($ticketType, $taken[(int) $ticketType->getId()] ?? 0);
        }

        $now = $clock->now()->setTimezone(new \DateTimeZone('UTC'));

        return $this->render('event/show.html.twig', [
            'event' => $event,
            'availability' => $availability,
            'started' => $event->hasStarted($now),
            'open' => $event->isOpenForReservations($now),
            'maxQuantity' => Reservation::MAX_QUANTITY,
        ]);
    }
}

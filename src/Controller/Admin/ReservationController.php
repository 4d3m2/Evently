<?php

namespace App\Controller\Admin;

use App\Dto\ReservationAdminFilter;
use App\Entity\User;
use App\Exception\ReservationRejectedException;
use App\Form\ReservationAdminFilterType;
use App\Repository\ReservationRepository;
use App\Service\ReservationService;
use App\Util\PageNumber;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Every reservation of every client, its detail page and its cancellation by an administrator. */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/reservations')]
class ReservationController extends AbstractController
{
    private const PER_PAGE = 15;

    #[Route('', name: 'admin_reservation_index', methods: ['GET'])]
    public function index(Request $request, FormFactoryInterface $formFactory, ReservationRepository $reservations): Response
    {
        $filter = new ReservationAdminFilter();
        $form = $formFactory->createNamed('', ReservationAdminFilterType::class, $filter);
        $form->handleRequest($request);

        // Invalid options are reported and ignored: the page still works, unfiltered.
        $rejected = $form->isSubmitted() && !$form->isValid();
        $effective = $rejected ? new ReservationAdminFilter() : $filter;

        $page = PageNumber::fromRequest($request);
        $paginator = $reservations->paginateForAdmin($page, self::PER_PAGE, $effective->event, $effective->status);
        $total = \count($paginator);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));

        if ($page > $pages) {
            $page = $pages;
            $paginator = $reservations->paginateForAdmin($page, self::PER_PAGE, $effective->event, $effective->status);
        }

        // The filters to keep in the pagination links: the effective ones, never the rejected input.
        $params = [];
        if (null !== $effective->event) {
            $params['event'] = $effective->event->getId();
        }
        if (null !== $effective->status) {
            $params['status'] = $effective->status->value;
        }

        return $this->render('admin/reservation/index.html.twig', [
            'form' => $form->createView(),
            'reservations' => $paginator,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'params' => $params,
            'filterRejected' => $rejected,
        ]);
    }

    /** The reference is the random public one, as in the client's URLs: no sequential id to enumerate. */
    #[Route('/{reference}', name: 'admin_reservation_show', requirements: ['reference' => '[0-9A-F]{16}'], methods: ['GET'])]
    public function show(string $reference, ReservationRepository $reservations, ClockInterface $clock): Response
    {
        $reservation = $reservations->findOneBy(['reference' => $reference]) ?? throw $this->createNotFoundException();

        return $this->render('admin/reservation/show.html.twig', [
            'reservation' => $reservation,
            'now' => $clock->now()->setTimezone(new \DateTimeZone('UTC')),
        ]);
    }

    /** WHO: the role. WHEN: the service, which is the same rule as for the client's own cancellation. */
    #[Route('/{reference}/cancel', name: 'admin_reservation_cancel', requirements: ['reference' => '[0-9A-F]{16}'], methods: ['POST'])]
    public function cancel(
        string $reference,
        Request $request,
        ReservationRepository $reservations,
        ReservationService $service,
        ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.security')]
        LoggerInterface $securityLogger,
    ): Response {
        $reservation = $reservations->findOneBy(['reference' => $reference]) ?? throw $this->createNotFoundException();

        // An array or a missing field is just "no token", never an HTTP 400.
        $token = $request->request->all()['_token'] ?? null;
        if (!\is_string($token) || !$this->isCsrfTokenValid('admin_cancel_'.$reference, $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $admin = $this->getUser();
        $context = [
            'admin_id' => $admin instanceof User ? $admin->getId() : null,
            'reservation_id' => $reservation->getId(),
        ];

        try {
            $service->cancel($reservation, $clock->now()->setTimezone(new \DateTimeZone('UTC')));
        } catch (ReservationRejectedException $exception) {
            $securityLogger->info('reservation.admin_cancel_rejected', $context + ['reason' => $exception->reason->value]);
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('admin_reservation_show', ['reference' => $reference]);
        }

        $securityLogger->info('reservation.cancelled_by_admin', $context + ['client_id' => $reservation->getUser()->getId()]);
        $this->addFlash('success', \sprintf('Reservation %s has been cancelled. Its places are available again.', $reservation->getFormattedReference()));

        return $this->redirectToRoute('admin_reservation_show', ['reference' => $reference]);
    }
}

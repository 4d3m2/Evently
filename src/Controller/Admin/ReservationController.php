<?php

namespace App\Controller\Admin;

use App\Dto\ReservationAdminFilter;
use App\Form\ReservationAdminFilterType;
use App\Repository\ReservationRepository;
use App\Util\PageNumber;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Every reservation of every client: read-only for now (the detail page and admin cancel come next). */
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
}

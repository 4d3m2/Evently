<?php

namespace App\Controller\Admin;

use App\Repository\EventRepository;
use App\Repository\ReservationRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class DashboardController extends AbstractController
{
    private const POPULAR_LIMIT = 5;

    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function index(UserRepository $users, EventRepository $events, ReservationRepository $reservations): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'accounts' => $users->count([]),
            'publishedEvents' => $events->countPublished(),
            'totals' => $reservations->totals(),
            'popular' => $reservations->mostBookedEvents(self::POPULAR_LIMIT),
        ]);
    }
}

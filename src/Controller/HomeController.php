<?php

namespace App\Controller;

use App\Repository\EventRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    private const FEATURED_EVENTS = 6;

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(EventRepository $events, ClockInterface $clock): Response
    {
        // Dates are stored in UTC and Doctrine does not convert them, so the "now" we compare with must be UTC too.
        $now = $clock->now()->setTimezone(new \DateTimeZone('UTC'));

        return $this->render('home/index.html.twig', [
            'events' => $events->findUpcomingPublished($now, self::FEATURED_EVENTS),
        ]);
    }
}

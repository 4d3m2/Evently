<?php

namespace App\Controller;

use App\Dto\EventFilter;
use App\Form\EventFilterType;
use App\Repository\EventRepository;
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
}

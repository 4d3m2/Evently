<?php

namespace App\Tests\Functional\Public;

use App\Entity\Event;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;

/**
 * What a visitor really gets for a draft event. The kernel runs without debug mode, like
 * production: in debug mode the error page lists the request's log lines, which in a test
 * include the INSERT that created the draft.
 */
class DraftVisibilityTest extends WebDatabaseTestCase
{
    protected function kernelOptions(): array
    {
        return ['debug' => false];
    }

    public function testADraftIsAPlain404AndRevealsNothingOfItsContent(): void
    {
        $id = $this->createDraft('Secret Draft', 'Hidden Venue');

        $this->client->request('GET', '/events/'.$id);
        $html = (string) $this->client->getResponse()->getContent();

        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('Secret Draft', $html);
        self::assertStringNotContainsString('Hidden Venue', $html);
        self::assertStringNotContainsString('A day of talks and workshops.', $html);
    }

    public function testADraftAndAnEventThatDoesNotExistGiveTheSameResponse(): void
    {
        $id = $this->createDraft('Secret Draft', 'Hidden Venue');

        $this->client->request('GET', '/events/'.$id);
        $draft = $this->client->getResponse();
        $draftStatus = $draft->getStatusCode();
        $draftBody = (string) $draft->getContent();

        $this->client->request('GET', '/events/999999');
        $unknown = $this->client->getResponse();

        self::assertSame(404, $draftStatus);
        self::assertSame($draftStatus, $unknown->getStatusCode());
        self::assertSame($draftBody, (string) $unknown->getContent(), 'A visitor must not be able to tell a draft from a missing event.');
    }

    private function createDraft(string $title, string $venueName): int
    {
        $venue = CatalogBuilder::venue($venueName);
        $event = CatalogBuilder::event($venue, $title);
        $ticketType = CatalogBuilder::ticketType($event);
        foreach ([$venue, $event, $ticketType] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
        $id = $event->getId();
        self::assertNotNull($id);
        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(Event::class, $id)?->isPublished());
        $this->entityManager->clear();

        return $id;
    }
}

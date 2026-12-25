<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Invoice;
use App\Invoice\InvoiceDesk;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\Samples;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class WebTest extends DatabaseTestCase
{
    public function testThePagesNeedAnOperator(): void
    {
        $this->browser->request('GET', '/');
        self::assertResponseStatusCodeSame(401);
        $this->browser->request('POST', '/demo/TEST-ACCEPT');
        self::assertNotSame(303, $this->browser->getResponse()->getStatusCode());
        self::assertSame(0, $this->em()->getRepository(Invoice::class)->count());
    }

    public function testAnOperatorCanFollowAndRepairAnInvoice(): void
    {
        $this->signIn();
        $invoice = $this->service(InvoiceDesk::class)->receive(Samples::input(number: 'INV-9', customer: 'TEST-REJECT'))->invoice;
        $this->work();

        $this->browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tbody', 'rejected');
        self::assertSelectorNotExists('.demo');

        $this->browser->clickLink('INV-9');
        $this->browser->submitForm('Submit again');
        self::assertResponseRedirects('/invoices/'.$invoice->getId());
        self::assertSame('ready', $this->statusOf($invoice));
        self::assertSame(1, $this->work());
    }

    public function testAnOperatorCanAskTheAuthorityNow(): void
    {
        $this->signIn();
        $invoice = $this->service(InvoiceDesk::class)->receive(Samples::input(customer: 'TEST-SLOW'))->invoice;
        $this->work();
        $this->browser->request('GET', '/invoices/'.$invoice->getId());
        self::assertSelectorTextContains('.note', 'no clear answer');
        self::assertSelectorExists('.station.unknown.here');
        $this->browser->submitForm('Ask the authority now');
        $this->work();

        self::assertSame('accepted', $this->statusOf($invoice));
        $this->browser->request('GET', '/invoices/'.$invoice->getId());
        self::assertSelectorExists('.track[aria-label="Route so far: received, ready, submitted, unknown, accepted"]');
        self::assertSelectorTextContains('.note', 'we asked before sending anything again');
    }

    public function testTheRouteShowsOnlyTheLatestTrip(): void
    {
        $this->signIn();
        $invoice = $this->service(InvoiceDesk::class)->receive(Samples::input(customer: 'TEST-REJECT'))->invoice;
        $this->work();
        $this->browser->request('GET', '/invoices/'.$invoice->getId());
        self::assertSelectorExists('.station.rejected.here');
        $this->browser->submitForm('Submit again');
        $this->browser->followRedirect();

        self::assertSelectorExists('.station.ready.here');
        self::assertSelectorNotExists('.station.rejected.seen');
        self::assertCount(1, $this->browser->getCrawler()->filter('.rail.gone'));
    }

    public function testAFormWithoutItsTokenIsRefused(): void
    {
        $this->signIn();
        $invoice = $this->service(InvoiceDesk::class)->receive(Samples::input(customer: 'TEST-REJECT'))->invoice;
        $this->work();
        $this->browser->request('POST', '/invoices/'.$invoice->getId().'/resubmit');

        self::assertSame('rejected', $this->statusOf($invoice));
    }

    public function testHealth(): void
    {
        $this->browser->request('GET', '/health');
        self::assertResponseIsSuccessful();
    }

    public function testTheFakeAuthorityChecksItsKey(): void
    {
        $this->browser->request('GET', '/fake-authority/invoices/01234567-89ab-7def-8123-456789abcdef');
        self::assertResponseStatusCodeSame(403);
    }

    /** A web request starts with a fresh entity manager, so read the invoice again. */
    private function statusOf(Invoice $invoice): ?string
    {
        $this->em()->clear();

        return $this->em()->find(Invoice::class, $invoice->getId())?->getMarking();
    }

    private function signIn(): void
    {
        $this->browser->loginUser(new InMemoryUser('operator', '', ['ROLE_OPERATOR']), 'web');
    }
}

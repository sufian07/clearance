<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Invoice;
use App\FakeAuthority\Scenario;
use App\Filing\CheckSubmission;
use App\Invoice\InvoiceDesk;
use App\Invoice\InvoiceList;
use App\Invoice\InvoiceStatus;
use App\Security\OperateVoter;
use Doctrine\DBAL\Connection;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

final class WebController extends AbstractController
{
    public function __construct(
        #[Target('demo.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
        private readonly bool $publicDemo,
    ) {
    }

    #[Route('/health', methods: ['GET'])]
    public function health(Connection $db): Response
    {
        $db->executeQuery('SELECT 1');

        return $this->json(['status' => 'ok']);
    }

    #[Route('/', name: 'invoices', methods: ['GET'])]
    #[IsGranted(OperateVoter::OPERATE)]
    public function index(
        InvoiceList $invoices,
        #[MapQueryParameter] ?InvoiceStatus $status = null,
        #[MapQueryParameter] ?Uuid $before = null,
    ): Response {
        $page = $invoices->page($status, $before);

        return $this->render('index.html.twig', [
            'invoices' => $page,
            'next' => InvoiceList::PAGE === \count($page) ? end($page)->getId() : null,
            'counts' => $invoices->counts(),
            'statuses' => InvoiceStatus::cases(),
            'current' => $status,
            'scenarios' => $this->publicDemo ? Scenario::cases() : [],
        ]);
    }

    #[Route('/invoices/{id}', name: 'invoice', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(OperateVoter::OPERATE)]
    public function show(#[MapEntity] Invoice $invoice): Response
    {
        return $this->render('show.html.twig', ['invoice' => $invoice, 'open' => $invoice->openSubmission()]);
    }

    #[Route('/invoices/{id}/resubmit', name: 'resubmit', methods: ['POST'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(OperateVoter::OPERATE)]
    #[IsCsrfTokenValid('operate')]
    public function resubmit(#[MapEntity] Invoice $invoice, InvoiceDesk $desk): Response
    {
        if ($this->allowed()) {
            try {
                $desk->resubmit($invoice->getId());
            } catch (\DomainException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->redirectToRoute('invoice', ['id' => $invoice->getId()], 303);
    }

    #[Route('/invoices/{id}/check', name: 'check', methods: ['POST'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(OperateVoter::OPERATE)]
    #[IsCsrfTokenValid('operate')]
    public function check(#[MapEntity] Invoice $invoice, MessageBusInterface $bus): Response
    {
        $open = $invoice->openSubmission();
        if (InvoiceStatus::Unknown === $invoice->getStatus() && null !== $open && $this->allowed()) {
            $bus->dispatch(new CheckSubmission($open->id));
            $this->addFlash('notice', 'Asking the authority now. Refresh in a few seconds.');
        }

        return $this->redirectToRoute('invoice', ['id' => $invoice->getId()], 303);
    }

    #[Route('/demo/{scenario}', name: 'demo', methods: ['POST'])]
    #[IsCsrfTokenValid('operate')]
    public function demo(Scenario $scenario, InvoiceDesk $desk, SampleInvoices $samples): Response
    {
        if (!$this->publicDemo) {
            throw $this->createNotFoundException();
        }
        if (!$this->allowed()) {
            return $this->redirectToRoute('invoices', [], 303);
        }
        $receipt = $desk->receive($samples->make($scenario));

        return $this->redirectToRoute('invoice', ['id' => $receipt->invoice->getId()], 303);
    }

    /** Operators are not limited. In the public demo everyone shares one allowance. */
    private function allowed(): bool
    {
        if ($this->publicDemo && !$this->limiter->create('demo')->consume()->isAccepted()) {
            $this->addFlash('error', 'The demo is busy. Please try again in a few minutes.');

            return false;
        }

        return true;
    }
}

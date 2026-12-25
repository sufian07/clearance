<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Invoice;
use App\Invoice\DuplicateInvoice;
use App\Invoice\InvoiceDesk;
use App\Invoice\InvoiceInput;
use App\Invoice\InvoiceList;
use App\Invoice\InvoiceStatus;
use App\Invoice\UblWriter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[Route('/v1/invoices', format: 'json')]
final readonly class ApiController
{
    public function __construct(private InvoiceDesk $desk)
    {
    }

    /** 201 for a new invoice, 200 when exactly the same one was sent before. */
    #[Route('', methods: ['POST'])]
    public function create(#[MapRequestPayload(acceptFormat: 'json')] InvoiceInput $input): JsonResponse
    {
        try {
            $receipt = $this->desk->receive($input);
        } catch (DuplicateInvoice $e) {
            return $this->problem(409, $e->getMessage(), ['existingId' => $e->existingId->toRfc4122()]);
        }

        return new JsonResponse(InvoiceView::full($receipt->invoice), $receipt->created ? 201 : 200, [
            'Location' => '/v1/invoices/'.$receipt->invoice->getId()->toRfc4122(),
        ]);
    }

    #[Route('', methods: ['GET'])]
    public function list(
        InvoiceList $invoices,
        #[MapQueryParameter] ?InvoiceStatus $status = null,
        #[MapQueryParameter] ?Uuid $before = null,
    ): JsonResponse {
        $page = $invoices->page($status, $before);

        return new JsonResponse([
            'data' => array_map(InvoiceView::summary(...), $page),
            'nextBefore' => InvoiceList::PAGE === \count($page) ? end($page)->getId()->toRfc4122() : null,
        ]);
    }

    #[Route('/{id}', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
    public function show(#[MapEntity] Invoice $invoice): JsonResponse
    {
        return new JsonResponse(InvoiceView::full($invoice));
    }

    /** Corrects an invoice that failed the checks or was rejected, and files it again. */
    #[Route('/{id}', methods: ['PUT'], requirements: ['id' => Requirement::UUID])]
    public function correct(#[MapEntity] Invoice $invoice, #[MapRequestPayload(acceptFormat: 'json')] InvoiceInput $input): JsonResponse
    {
        try {
            return new JsonResponse(InvoiceView::full($this->desk->correct($invoice->getId(), $input)));
        } catch (\DomainException $e) {
            return $this->problem(409, $e->getMessage());
        }
    }

    #[Route('/{id}/ubl', methods: ['GET'], requirements: ['id' => Requirement::UUID], format: 'xml')]
    public function ubl(#[MapEntity] Invoice $invoice, UblWriter $writer): Response
    {
        return new Response($writer->write($invoice), 200, ['Content-Type' => 'application/xml']);
    }

    /** @param array<string, string> $extra */
    private function problem(int $status, string $detail, array $extra = []): JsonResponse
    {
        return new JsonResponse(['status' => $status, 'detail' => $detail] + $extra, $status, ['Content-Type' => 'application/problem+json']);
    }
}

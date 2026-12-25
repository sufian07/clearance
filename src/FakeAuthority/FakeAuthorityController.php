<?php

declare(strict_types=1);

namespace App\FakeAuthority;

use App\Entity\FakeFiling;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stands in for a real tax authority. The customer's tax ID decides what happens,
 * in the way payment providers publish test card numbers. See Scenario.
 *
 * It behaves as a separate service: the rest of the app reaches it only over HTTP.
 */
#[Route('/fake-authority/invoices/{key}', requirements: ['key' => '[0-9a-f-]{36}'])]
final readonly class FakeAuthorityController
{
    private const int SECONDS_TOO_SLOW = 5;
    private const int SECONDS_TO_DECIDE = 15;

    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $clock,
        #[Autowire('%env(AUTHORITY_KEY)%')]
        #[\SensitiveParameter]
        private string $authorityKey,
    ) {
    }

    #[Route('', methods: ['PUT'])]
    public function file(string $key, Request $request): JsonResponse
    {
        $this->checkKey($request);
        $filing = $this->em->find(FakeFiling::class, $key);
        if (null !== $filing && FakeFiling::LOST !== $filing->status) {
            return $this->answer($filing); // Same key again: same answer, nothing new filed.
        }

        [$supplier, $number, $customer] = $this->read($request->getContent());
        $scenario = Scenario::tryFrom($customer) ?? Scenario::Accept;

        if (null === $filing) {
            $filing = new FakeFiling($key, $supplier, $number, FakeFiling::ACCEPTED, null, $this->clock->now());
            $this->em->persist($filing);
            if (Scenario::Lost === $scenario) {
                $filing->status = FakeFiling::LOST;
                $this->em->flush();
                $this->clock->sleep(self::SECONDS_TOO_SLOW);

                return new JsonResponse(['status' => 'error'], 504);
            }
        }

        $filing->status = FakeFiling::ACCEPTED;
        if ($this->isAlreadyFiled($filing)) {
            $filing->status = FakeFiling::REJECTED;
            $filing->reason = 'An invoice with this number was already filed.';
        } elseif (Scenario::Reject === $scenario) {
            $filing->status = FakeFiling::REJECTED;
            $filing->reason = 'The customer tax ID is not registered.';
        } elseif (Scenario::Pending === $scenario) {
            $filing->status = FakeFiling::PENDING;
        }
        $this->em->flush();

        if (Scenario::Slow === $scenario) {
            $this->clock->sleep(self::SECONDS_TOO_SLOW); // Filed, but the caller has given up waiting.
        }

        return $this->answer($filing);
    }

    #[Route('', methods: ['GET'])]
    public function status(string $key, Request $request): JsonResponse
    {
        $this->checkKey($request);
        $filing = $this->em->find(FakeFiling::class, $key);
        if (null === $filing || FakeFiling::LOST === $filing->status) {
            return new JsonResponse(['status' => 'not_found'], 404);
        }
        if (FakeFiling::PENDING === $filing->status
            && $this->clock->now() >= $filing->receivedAt->modify('+'.self::SECONDS_TO_DECIDE.' seconds')) {
            $filing->status = FakeFiling::ACCEPTED;
            $this->em->flush();
        }

        return $this->answer($filing);
    }

    private function answer(FakeFiling $filing): JsonResponse
    {
        return new JsonResponse([
            'status' => $filing->status,
            'reference' => $filing->reference(),
            'reason' => $filing->reason,
        ], FakeFiling::PENDING === $filing->status ? 202 : 200);
    }

    private function isAlreadyFiled(FakeFiling $filing): bool
    {
        $others = $this->em->getRepository(FakeFiling::class)->findBy([
            'supplierTaxId' => $filing->supplierTaxId,
            'number' => $filing->number,
            'status' => [FakeFiling::ACCEPTED, FakeFiling::PENDING],
        ]);

        return array_any($others, static fn (FakeFiling $other) => $other->filingKey !== $filing->filingKey);
    }

    private function checkKey(Request $request): void
    {
        if ('' === $this->authorityKey
            || !hash_equals('Bearer '.$this->authorityKey, (string) $request->headers->get('Authorization'))) {
            throw new AccessDeniedHttpException('Wrong authority key.');
        }
    }

    /** @return array{string, string, string} supplier tax ID, invoice number, customer tax ID */
    private function read(string $xml): array
    {
        $doc = new \DOMDocument();
        if ('' === $xml || !@$doc->loadXML($xml, \LIBXML_NONET)) {
            throw new BadRequestHttpException('The body is not XML.');
        }
        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('u', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $value = static function (string $path) use ($xpath): string {
            $text = $xpath->evaluate('string('.$path.')');
            if (!\is_string($text) || '' === $text) {
                throw new BadRequestHttpException('The invoice is missing a required field.');
            }

            return $text;
        };

        return [
            $value('/u:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID'),
            $value('/u:Invoice/cbc:ID'),
            $value('/u:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID'),
        ];
    }
}

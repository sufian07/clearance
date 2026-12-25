<?php

declare(strict_types=1);

namespace App\Filing;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Talks to the authority. It never throws for a bad answer: anything that is not
 * a clear yes, no or "not here" is Unclear, because guessing could file twice.
 */
final readonly class AuthorityClient
{
    public function __construct(
        #[Target('authority.client')]
        private HttpClientInterface $client,
    ) {
    }

    public function file(Uuid $key, string $xml): Answer
    {
        return $this->ask(fn () => $this->client->request('PUT', 'invoices/'.$key->toRfc4122(), [
            'headers' => ['Content-Type' => 'application/xml'],
            'body' => $xml,
        ]), false);
    }

    public function status(Uuid $key): Answer
    {
        return $this->ask(fn () => $this->client->request('GET', 'invoices/'.$key->toRfc4122()), true);
    }

    /** @param \Closure(): ResponseInterface $call */
    private function ask(\Closure $call, bool $canBeMissing): Answer
    {
        try {
            $response = $call();
            $code = $response->getStatusCode();
            $body = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface $e) {
            return new Answer(AnswerKind::Unclear, detail: 'No answer: '.mb_substr($e->getMessage(), 0, 300));
        }

        $body = \is_array($body) ? $body : [];
        $status = $body['status'] ?? null;
        $reference = \is_string($body['reference'] ?? null) ? mb_substr($body['reference'], 0, 100) : null;
        $reason = \is_string($body['reason'] ?? null) ? mb_substr($body['reason'], 0, 500) : null;

        return match (true) {
            // The body must say so too: a 404 from a proxy or a wrong address proves nothing.
            $canBeMissing && 404 === $code && 'not_found' === $status => new Answer(AnswerKind::NotFound),
            200 === $code && 'accepted' === $status => new Answer(AnswerKind::Accepted, $reference),
            200 === $code && 'rejected' === $status => new Answer(AnswerKind::Rejected, $reference, $reason ?? 'No reason given.'),
            \in_array($code, [200, 202], true) && 'pending' === $status => new Answer(AnswerKind::Pending, $reference),
            default => new Answer(AnswerKind::Unclear, detail: \sprintf('Unexpected answer with HTTP status %d.', $code)),
        };
    }
}

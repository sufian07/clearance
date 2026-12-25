<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\FakeAuthority\FakeAuthorityController;
use App\Filing\AuthorityClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/** Runs against a real PostgreSQL. Each test is rolled back afterwards. */
abstract class DatabaseTestCase extends WebTestCase
{
    protected KernelBrowser $browser;
    protected MockClock $clock;
    protected AuthorityBridge $authority;

    protected function setUp(): void
    {
        $this->browser = self::createClient();
        $this->browser->disableReboot();
        $this->clock = new MockClock('2027-01-10 12:00:00', 'UTC');
        Clock::set($this->clock);
        $this->authority = new AuthorityBridge($this->service(FakeAuthorityController::class), $this->clock, 'test-authority-key');
        self::getContainer()->set(AuthorityClient::class, new AuthorityClient($this->authority));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected function em(): EntityManagerInterface
    {
        return $this->service(EntityManagerInterface::class);
    }

    /** @param array<string, mixed>|null $body */
    protected function api(string $method, string $path, ?array $body = null, ?string $token = 'test-api-token'): Response
    {
        $server = ['CONTENT_TYPE' => 'application/json'] + (null === $token ? [] : ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        $this->browser->request($method, $path, server: $server, content: null === $body ? '' : json_encode($body, \JSON_THROW_ON_ERROR));

        return $this->browser->getResponse();
    }

    /** @return array<string, mixed> */
    protected function json(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /** Does what a worker does with the messages queued so far. Returns how many there were. */
    protected function work(): int
    {
        $queue = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(DoctrineTransport::class, $queue);
        $messages = [];
        while ([] !== $batch = iterator_to_array($queue->get(), false)) {
            foreach ($batch as $envelope) {
                $queue->ack($envelope);
                $messages[] = $envelope;
            }
        }
        foreach ($messages as $envelope) {
            $this->service(MessageBusInterface::class)->dispatch($envelope->with(new ReceivedStamp('async')));
        }

        return \count($messages);
    }
}

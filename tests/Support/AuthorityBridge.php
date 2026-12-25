<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\FakeAuthority\FakeAuthorityController;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Joins the authority client to the fake authority without a network. If the
 * authority "sleeps" longer than the client would wait, the call times out, but
 * whatever the authority stored stays stored. That is the case worth testing.
 */
final class AuthorityBridge extends MockHttpClient
{
    /** @var list<string> */
    public array $calls = [];
    public ?\Closure $beforeAnswer = null;

    public function __construct(FakeAuthorityController $authority, MockClock $clock, string $key)
    {
        parent::__construct(function (string $method, string $url, array $options) use ($authority, $clock, $key): MockResponse {
            $this->calls[] = $method;
            $id = basename($url);
            $request = Request::create($url, $method, content: \is_string($options['body'] ?? null) ? $options['body'] : '');
            $request->headers->set('Authorization', 'Bearer '.$key);
            $started = $clock->now();
            try {
                $answer = 'PUT' === $method ? $authority->file($id, $request) : $authority->status($id, $request);
            } catch (HttpException $e) {
                return new MockResponse('{}', ['http_code' => $e->getStatusCode()]);
            }
            if (null !== $this->beforeAnswer) {
                ($this->beforeAnswer)();
            }
            if ($clock->now()->getTimestamp() - $started->getTimestamp() > 3) {
                return new MockResponse('', ['error' => 'Timed out']);
            }

            return new MockResponse((string) $answer->getContent(), ['http_code' => $answer->getStatusCode()]);
        }, 'http://authority.test/fake-authority/');
    }
}

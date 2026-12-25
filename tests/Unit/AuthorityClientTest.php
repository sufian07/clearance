<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Filing\AnswerKind;
use App\Filing\AuthorityClient;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Uid\Uuid;

final class AuthorityClientTest extends TestCase
{
    #[TestWith([200, '{"status":"accepted"}', AnswerKind::Accepted])]
    #[TestWith([200, '{"status":"rejected"}', AnswerKind::Rejected])]
    #[TestWith([202, '{"status":"pending"}', AnswerKind::Pending])]
    #[TestWith([404, '{"status":"not_found"}', AnswerKind::NotFound])]
    #[TestWith([404, '<h1>Not found</h1>', AnswerKind::Unclear])] // Perhaps a proxy, so it proves nothing.
    #[TestWith([200, '', AnswerKind::Unclear])]
    #[TestWith([200, '[]', AnswerKind::Unclear])]
    #[TestWith([200, '"accepted"', AnswerKind::Unclear])]
    #[TestWith([401, '{"status":"accepted"}', AnswerKind::Unclear])]
    #[TestWith([500, '{"status":"rejected"}', AnswerKind::Unclear])]
    public function testReadsAStatus(int $code, string $body, AnswerKind $expected): void
    {
        self::assertSame($expected, $this->client(new MockResponse($body, ['http_code' => $code]))->status(Uuid::v7())->kind);
    }

    public function testABrokenConnectionIsUnclear(): void
    {
        $client = $this->client(new MockResponse('', ['error' => 'Connection reset']));
        self::assertSame(AnswerKind::Unclear, $client->file(Uuid::v7(), '<Invoice/>')->kind);
    }

    public function testNotFoundMeansNothingWhenSending(): void
    {
        $client = $this->client(new MockResponse('{"status":"not_found"}', ['http_code' => 404]));
        self::assertSame(AnswerKind::Unclear, $client->file(Uuid::v7(), '<Invoice/>')->kind);
    }

    private function client(MockResponse $response): AuthorityClient
    {
        return new AuthorityClient(new MockHttpClient($response, 'http://authority.test/'));
    }
}

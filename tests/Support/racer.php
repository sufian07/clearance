<?php

declare(strict_types=1);

// One contestant in ConcurrencyTest: gets ready, waits for the start time, then acts.

use App\Filing\InvoiceFiler;
use App\Invoice\InvoiceDesk;
use App\Kernel;
use App\Tests\Support\Samples;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Uid\Uuid;

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
require dirname(__DIR__).'/bootstrap.php';

[, $action, $argument, $start] = $_SERVER['argv'];
$kernel = new Kernel('test', true);
$kernel->boot();
$services = $kernel->getContainer()->get('test.service_container');
assert($services instanceof ContainerInterface);
$filer = $services->get(InvoiceFiler::class);
$desk = $services->get(InvoiceDesk::class);
$connection = $services->get(Connection::class);
$connection->executeQuery('SELECT 1'); // Connect now, so the race itself is only about the work.
time_sleep_until((float) $start);

echo match ($action) {
    'claim' => null === $filer->claim(Uuid::fromString($argument)) ? 'skipped' : 'claimed',
    'receive' => $desk->receive(Samples::input(number: $argument, date: '2026-01-10'))->created ? 'created' : 'repeat',
    default => throw new InvalidArgumentException('Unknown action.'),
};

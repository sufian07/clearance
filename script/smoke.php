<?php

// Files one invoice per scenario against a running server and waits for the results.
// Usage: php script/smoke.php http://127.0.0.1:8080 API_TOKEN

[, $base, $token] = $argv;

function call(string $method, string $url, ?array $body = null): array
{
    global $token;
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => "Authorization: Bearer $token\r\nContent-Type: application/json",
        'content' => null === $body ? '' : json_encode($body),
        'ignore_errors' => true,
        'timeout' => 10,
    ]]);
    $text = @file_get_contents($url, false, $context);
    preg_match('/ (\d{3})/', http_get_last_response_headers()[0] ?? '', $status);

    return [(int) ($status[1] ?? 0), json_decode((string) $text, true)];
}

for ($i = 0; 200 !== call('GET', "$base/health")[0]; ++$i) {
    $i < 40 || exit("The server did not start.\n");
    sleep(1);
}

// The final status, and how many times the invoice must have been sent.
$expected = [
    'TEST-ACCEPT' => ['accepted', 1],
    'TEST-REJECT' => ['rejected', 1],
    'TEST-SLOW' => ['accepted', 1],
    'TEST-LOST' => ['accepted', 2],
    'TEST-PENDING' => ['accepted', 1],
];
$ids = [];
$run = bin2hex(random_bytes(3));
foreach (array_keys($expected) as $customer) {
    [$status, $invoice] = call('POST', "$base/v1/invoices", [
        'number' => "SMOKE-$run-$customer", 'issueDate' => gmdate('Y-m-d'), 'currency' => 'EUR',
        'supplier' => ['name' => 'Smoke test', 'taxId' => 'SMOKE-1'],
        'customer' => ['name' => 'Customer', 'taxId' => $customer],
        'lines' => [['description' => 'Work', 'quantity' => '1', 'unitPrice' => '10.00', 'taxRate' => '20']],
        'totals' => ['net' => '10.00', 'tax' => '2.00', 'gross' => '12.00'],
    ]);
    201 === $status || exit("Creating $customer gave HTTP $status.\n");
    $ids[$customer] = $invoice['id'];
}

$start = time();
$failed = false;
foreach ($expected as $customer => [$final, $attempts]) {
    do {
        [, $invoice] = call('GET', "$base/v1/invoices/{$ids[$customer]}");
        $done = in_array($invoice['status'], ['accepted', 'rejected'], true);
        $done || usleep(500_000);
    } while (!$done && time() - $start < 60);
    $sent = $invoice['submissions'][0]['attempts'] ?? 0;
    $ok = $invoice['status'] === $final && $sent === $attempts;
    $failed = $failed || !$ok;
    printf("%s %-13s %s, sent %d time(s): %s\n", $ok ? 'ok  ' : 'FAIL', $customer, $invoice['status'], $sent, implode(' > ', array_column($invoice['history'], 'to')));
}
exit($failed ? 1 : 0);

<?php

// Writes a CSV of made-up invoices with two lines each, for timing the import.
// Usage: php script/make-csv.php 1000 > var/invoices.csv

$count = (int) ($argv[1] ?? 1000);
$run = bin2hex(random_bytes(3));
$out = fopen('php://stdout', 'w');
$put = static fn (array $row) => fputcsv($out, $row, escape: '');
$put(explode(',', 'number,issue_date,currency,supplier_name,supplier_tax_id,customer_name,customer_tax_id,net_total,tax_total,gross_total,description,quantity,unit_price,tax_rate,exemption_reason'));
for ($i = 1; $i <= $count; ++$i) {
    $head = ["T-$run-$i", '2026-12-01', 'EUR', 'Example Supplies', 'EXAMPLE-SUPPLIER', 'Example Customer', 'TEST-ACCEPT', '110.00', '20.00', '130.00'];
    $put([...$head, 'Work, hours', '2', '50.00', '20', '']);
    $put([...$head, 'Booklet', '1', '10.00', '0', 'Exempt educational material']);
}

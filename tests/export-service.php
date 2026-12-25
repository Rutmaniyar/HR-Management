<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/Services/ExportService.php';

$cell = new ReflectionMethod(App\Services\ExportService::class, 'spreadsheetCell');
$cases = [
    '=1+1' => "\t=1+1",
    '+SUM(1,2)' => "\t+SUM(1,2)",
    '-2+3' => "\t-2+3",
    '@NOW()' => "\t@NOW()",
    '  =1+1' => "\t  =1+1",
    "\r=1+1" => "\t\r=1+1",
    '＝1+1' => "\t＝1+1",
    'Ordinary text' => 'Ordinary text',
    '123' => '123',
];

foreach ($cases as $input => $expected) {
    if ($cell->invoke(null, $input) !== $expected) {
        throw new RuntimeException('Spreadsheet CSV cell was not neutralised: ' . var_export($input, true));
    }
}

echo "Spreadsheet CSV checks passed.\n";

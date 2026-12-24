<?php

declare(strict_types=1);

use App\Modules\Bank\Matching\BankWords;
use App\Modules\Bank\Reading\StatementReader;
use App\Modules\Bank\Reading\StatementRow;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$csv = function (string $text): string {
    file_put_contents($file = tempnam(sys_get_temp_dir(), 's').'.csv', $text);

    return $file;
};
$short = fn (array $rows): array => array_map(fn (StatementRow $r): array => [$r->dated, $r->amountPaise, $r->balancePaise], $rows);

it('reads a whole statement and proves that it adds up', function (): void {
    $read = app(StatementReader::class)->read(base_path('tests/Fixtures/statements/hdfc-style.csv'));
    expect($read->rows)->toHaveCount(11)->and($read->problems)->toBe([])->and($read->balances)->toBeTrue()
        ->and($read->openingPaise())->toBe(50_000_000)->and($read->closingPaise())->toBe(23_854_430)
        ->and($read->rows[0]->dated)->toBe('2026-12-01')->and($read->rows[1]->amountPaise)->toBe(11_800_000)->and($read->rows[8]->amountPaise)->toBe(-1_770);
});

it('reads the layouts of different banks', function (string $text, array $want) use ($csv, $short): void {
    expect($short(app(StatementReader::class)->read($csv($text))->rows))->toBe($want);
})->with([
    'two amount columns, newest first' => ["Txn Date,Description,Ref No./Cheque No.,Debit,Credit,Balance\n5 Dec 2026,BY TRANSFER,,,500.00,1400.00\n1 Dec 2026,TO TRANSFER,,100.00,,900.00", [['2026-12-01', -10_000, 90_000], ['2026-12-05', 50_000, 140_000]]],
    'one amount with Dr or Cr beside it' => ["S.No,Transaction Date,Transaction Remarks,Amount (INR),Dr/Cr,Balance (INR)\n1,01-12-2026,X,\"1,234.50\",DR,\"8,765.50\"\n2,02-12-2026,Y,100.00,CR,\"8,865.50\"", [['2026-12-01', -123_450, 876_550], ['2026-12-02', 10_000, 886_550]]],
    'Dr and Cr inside the amount, words on two rows' => ["Date,Particulars,Amount\n01.12.2026,NEFT TO,250.00Dr\n,ROHAN DAS,\n02.12.2026,FROM X,90.00 Cr", [['2026-12-01', -25_000, null], ['2026-12-02', 9_000, null]]],
    'an opening line without an amount' => ["Tran Date,Particulars,Withdrawals,Deposits,Balance\n01/12/2026,OPENING BALANCE,,,1000.00\n02/12/2026,A,10,,990.00", [['2026-12-02', -1_000, 99_000]]],
    'an account that is overdrawn' => ["Date,Description,Debit,Credit,Balance\n01/12/2026,A,500.00,0.00,-400.00\n02/12/2026,B,0.00,150.00,(250.00)", [['2026-12-01', -50_000, -40_000], ['2026-12-02', 15_000, -25_000]]],
]);

it('reads new and old Excel files with real dates', function (string $writer, string $ending) use ($short): void {
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->fromArray([['My Bank'], ['Date', 'Narration', 'Withdrawal', 'Deposit', 'Closing Balance'], [Date::PHPToExcel(new DateTime('2026-12-03')), 'A', 0.1 + 0.2, null, 99.7], [Date::PHPToExcel(new DateTime('2026-12-04')), '=1+1', null, 1500.55, 1600.25]]);
    $sheet->getStyle('A3:A4')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    $file = tempnam(sys_get_temp_dir(), 's').".{$ending}";
    (new $writer($book))->save($file);
    $read = app(StatementReader::class)->read($file);
    expect($short($read->rows))->toBe([['2026-12-03', -30, 9_970], ['2026-12-04', 150_055, 160_025]])->and($read->balances)->toBeTrue();
})->with([[Xlsx::class, 'xlsx'], [Xls::class, 'xls']]);

it('finds a line that is missing', function () use ($csv): void {
    $read = app(StatementReader::class)->read($csv("Date,Narration,Debit,Credit,Balance\n01/12/2026,A,100,,900\n04/12/2026,B,50,,800"));
    expect($read->balances)->toBeFalse()->and($read->problems[0])->toContain('4 December');
});

it('asks for the columns when it does not know the words, then reads', function () use ($csv, $short): void {
    $file = $csv("Tag,Was,Raus,Rein\n01/12/2026,A,100.00,\n02/12/2026,B,,70.00");
    $reader = app(StatementReader::class);
    $read = $reader->read($file);
    expect($read->isReadable())->toBeFalse()->and($read->sample[1])->toBe(['01/12/2026', 'A', '100', '']);
    expect($short($reader->read($file, false, ['date' => 0, 'words' => 1, 'out' => 2, 'in' => 3])->rows))->toBe([['2026-12-01', -10_000, null], ['2026-12-02', 7_000, null]]);
});

it('explains a file it cannot open', function (): void {
    file_put_contents($file = tempnam(sys_get_temp_dir(), 's').'.xlsx', "PK\x03\x04 broken");
    expect(app(StatementReader::class)->read($file)->problems[0])->toContain('could not open');
});

it('knows money out and in on a card', function () use ($csv): void {
    $read = app(StatementReader::class)->read($csv("Date,Transaction Details,Amount\n01/12/2026,AWS,\"1,000.00\"\n05/12/2026,PAYMENT RECEIVED,500.00 CR"), true);
    expect(array_map(fn (StatementRow $r): int => $r->amountPaise, $read->rows))->toBe([-100_000, 50_000]);
});

it('finds the name in the words of the bank', fn (string $words, ?string $party) => expect(BankWords::party($words))->toBe($party))->with([
    ['UPI-RAJU AUTO-RAJUAUTO@OKAXIS-UTIB0000001-633512345601-AUTO', 'raju auto'],
    ['UPI/635212345603/Payment/lakshmi.pantry@oksbi/State Bank', 'lakshmi pantry'],
    ['NEFT DR-ICIC0000001-ROHAN DAS-NETBANK, MUM-N337123456', 'rohan das'],
    ['MMT/IMPS/635612345604/rent/Star Estates/HDFC', 'rent'],
    ['POS 4166XXXXXXXX1234 LAKSHMI PANTRY ST', 'lakshmi pantry st'],
    ['UPI/P2M/635212345603/City Computers/Payment/YES BANK', 'city computers'],
    ['0000123', null],
]);

it('sees a name also when the bank cut it, and is not fooled by common words', fn (string $words, string $name, bool $has) => expect(BankWords::hasName($words, $name))->toBe($has))->with([
    ['UPI-LAKSHMI PANTRY ST-X@YBL', 'Lakshmi Pantry Stores', true],
    ['NEFT CR-BRIGHT RETAIL PVT LTD-N33', 'Bright Retail Private Limited', true],
    ['NEFT-DELTA SOLUTIONS-N33', 'Omega Solutions', false],
    ['UPI-RAMESH KUMAR-X', 'Suresh Kumar', false],
    ['UPI-RAJU AUTO', 'Al', false],
]);

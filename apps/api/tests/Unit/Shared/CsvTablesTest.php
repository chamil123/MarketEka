<?php

declare(strict_types=1);

use App\Shared\Privacy\CsvTables;

/**
 * The copy of a member's data as spreadsheets (K-4-18): a file for each section, nested lists of
 * items in their own file, safe to open in a spreadsheet.
 */
it('writes a file for each section, a row for each item, and a single record as one row', function (): void {
    $files = CsvTables::of([
        'account' => ['id' => 'U1', 'name' => 'Nimal', 'marketing' => false],
        'ads' => [
            ['id' => 'A1', 'title' => 'Toyota Axio, 2017', 'price' => 4_850_000, 'details' => ['year' => 2017]],
            ['id' => 'A2', 'title' => 'ටොයෝටා', 'price' => null, 'sold' => true],
        ],
        'blocked' => [],
    ]);

    expect(array_keys($files))->toBe(['account.csv', 'ads.csv'])
        ->and($files['account.csv'])->toBe("\u{FEFF}id,name,marketing\r\nU1,Nimal,false\r\n")
        ->and($files['ads.csv'])->toBe("\u{FEFF}id,title,price,details,sold\r\nA1,\"Toyota Axio, 2017\",4850000,\"{\"\"year\"\":2017}\",\r\nA2,ටොයෝටා,,,true\r\n");
});

it('puts a list of items inside an item in its own file, each row with the id it belongs to', function (): void {
    $files = CsvTables::of([
        'conversations' => [
            ['id' => 'C1', 'ad' => 'A1', 'messages' => [['from' => 'you', 'text' => 'Hi'], ['from' => 'other', 'text' => "Two\nlines"]]],
            ['id' => 'C2', 'ad' => 'A2', 'messages' => []],
        ],
    ]);

    expect($files['conversations.csv'])->toBe("\u{FEFF}id,ad\r\nC1,A1\r\nC2,A2\r\n")
        ->and($files['conversations.messages.csv'])->toBe("\u{FEFF}conversation_id,from,text\r\nC1,you,Hi\r\nC1,other,\"Two\nlines\"\r\n");
});

it('never lets a spreadsheet run a cell as a formula', function (): void {
    $files = CsvTables::of(['messages' => [['text' => '=HYPERLINK("http://x.example","pay here")'], ['text' => '+94 77 123 4567'], ['text' => '@once'], ['text' => '-5']]]);

    expect($files['messages.csv'])->toBe("\u{FEFF}text\r\n\"'=HYPERLINK(\"\"http://x.example\"\",\"\"pay here\"\")\"\r\n'+94 77 123 4567\r\n'@once\r\n'-5\r\n");
});

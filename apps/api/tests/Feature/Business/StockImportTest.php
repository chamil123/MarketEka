<?php

declare(strict_types=1);

use App\Modules\Business\Actions\BusinessPersonalData;
use App\Modules\Business\Actions\BusinessRetention;
use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\ImportJob;
use App\Modules\Business\Models\ImportRow;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Audit\AuditEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

/*
 * A business's stock files (K-5-06, LST-12; 09 §5.10): a CSV or Excel file of ads for one
 * category is read and every row checked with the posting wizard's own rules; the member sees
 * what to fix row by row, and then a draft is made of each right row. A draft is not an ad: it
 * still needs its photos, and review.
 */

beforeEach(function (): void {
    config(['features.business_accounts.default' => true]);
    signInMemberByCode()->assertOk();
    $this->member = User::query()->latest('id')->firstOrFail();
    $this->business = importShop($this->member);
});

function importShop(User $owner, string $status = 'verified'): Business
{
    $business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id, 'owner_user_id' => $owner->id, 'name' => 'Lanka Motors',
        'slug' => 'lanka-motors-'.$owner->id, 'type' => BusinessType::Company, 'registration_no' => 'PV/'.$owner->id.'77',
        'verification_status' => $status, 'verified_at' => $status === 'verified' ? now() : null, 'status' => 'active',
    ]);
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $owner->id, 'role' => BusinessMember::OWNER, 'created_at' => now()]);

    return $business;
}

const CAR_HEADINGS = ['title', 'description', 'price', 'negotiable', 'district', 'city', 'condition', 'vehicle_brand', 'vehicle_model', 'body_type', 'year_made', 'mileage_km', 'fuel', 'transmission', 'engine_cc', 'registered_owner'];

/** A right row for the cars category, as a dealer would type it: choices by their names. */
function carRow(array $changes = []): array
{
    return array_values([
        'title' => 'Toyota Axio 2017, one owner', 'description' => 'Well kept, full service record at the agent. Leasing cleared.',
        'price' => '48.5 lakhs', 'negotiable' => 'yes', 'district' => 'Colombo', 'city' => 'Angulana',
        'condition' => 'Used', 'vehicle_brand' => 'Toyota', 'vehicle_model' => 'Axio', 'body_type' => 'Saloon / sedan',
        'year_made' => '2017', 'mileage_km' => '85,000', 'fuel' => 'පෙට්‍රල්', 'transmission' => 'automatic', 'engine_cc' => '1500',
        'registered_owner' => 'ඔව්', ...$changes,
    ]);
}

/** @param list<list<string>> $lines */
function csvFile(array $lines, string $delimiter = ',', string $name = 'stock.csv'): UploadedFile
{
    $stream = fopen('php://memory', 'w+b');
    foreach ($lines as $line) {
        fputcsv($stream, $line, $delimiter, '"', '');
    }
    rewind($stream);

    return UploadedFile::fake()->createWithContent($name, "\xEF\xBB\xBF".stream_get_contents($stream));
}

/** A small workbook: the headings as shared texts, the rest typed in place, numbers as numbers. */
function xlsxFile(array $lines): UploadedFile
{
    $shared = [];
    $rows = '';
    foreach (array_values($lines) as $r => $line) {
        $cells = '';
        foreach (array_values($line) as $c => $text) {
            $address = chr(65 + $c).($r + 1);
            if ($text === '') {
                continue;
            }
            if ($r === 0) {
                $shared[] = $text;
                $cells .= '<c r="'.$address.'" t="s"><v>'.(count($shared) - 1).'</v></c>';
            } elseif (is_numeric($text)) {
                $cells .= '<c r="'.$address.'"><v>'.$text.'</v></c>';
            } else {
                $cells .= '<c r="'.$address.'" t="inlineStr"><is><t>'.htmlspecialchars($text, ENT_XML1).'</t></is></c>';
            }
        }
        $rows .= '<row r="'.($r + 1).'">'.$cells.'</row>';
    }
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Stock" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.implode('', array_map(static fn (string $text): string => '<si><t>'.htmlspecialchars($text, ENT_XML1).'</t></si>', $shared)).'</sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rows.'</sheetData></worksheet>');
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return UploadedFile::fake()->createWithContent('stock.xlsx', $bytes);
}

function uploadStock(UploadedFile $file, string $category = 'cars', string $adType = 'sell'): TestResponse
{
    return test()->withHeaders(fromWebsite(['Accept' => 'application/json']))->post('/api/v1/me/business/imports', ['file' => $file, 'category' => $category, 'ad_type' => $adType]);
}

function confirmStock(string $id): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/me/business/imports/{$id}/confirm");
}

it('lists the columns of a category\'s file: the fixed ones, then its fields, without the map point', function (): void {
    $cars = test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/imports/columns?category=cars&ad_type=sell')->assertOk();
    $columns = collect($cars->json('data'))->keyBy('key');

    expect(array_slice($columns->keys()->all(), 0, 8))->toBe(['title', 'description', 'price', 'price_confirmed', 'negotiable', 'district', 'city', 'condition'])
        ->and($columns['title'])->toMatchArray(['label' => 'Title', 'required' => true, 'kind' => 'text'])
        ->and($columns['price'])->toMatchArray(['required' => true, 'kind' => 'price'])
        ->and($columns['fuel'])->toMatchArray(['label' => 'Fuel type', 'required' => true, 'kind' => 'choice'])
        ->and($columns['fuel']['choices'])->toContain('Petrol', 'Hybrid')
        ->and($columns['vehicle_model']['more_choices'])->toBeGreaterThan(0)
        ->and($columns['year_made']['kind'])->toBe('year')
        // Required only unless the car is new: a row may leave it empty.
        ->and($columns['mileage_km']['required'])->toBeFalse()
        ->and($columns['registered_owner']['kind'])->toBe('yes_no')
        ->and($cars->json('meta'))->toBe(['max_rows' => 200, 'max_bytes' => 2 * 1024 * 1024]);

    $land = collect(test()->withHeaders(fromWebsite(['X-Locale' => 'si']))->getJson('/api/v1/me/business/imports/columns?category=land-sale&ad_type=sell')->assertOk()->json('data'))->keyBy('key');
    expect($land->has('map_pin'))->toBeFalse()
        ->and($land['land_size'])->toMatchArray(['kind' => 'number', 'label' => 'ඉඩමේ ප්‍රමාණය'])
        ->and($land['land_size']['units'])->toHaveCount(2)
        ->and($land['title']['label'])->toBe('මාතෘකාව');

    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/imports/columns?category=no-such&ad_type=sell')->assertNotFound()->assertJsonPath('error.code', 'category_not_found');
});

it('checks every row first, then makes a draft of each right row when the member says so', function (): void {
    $file = csvFile([
        [...CAR_HEADINGS, 'Stock no'],
        carRow(),
        carRow(['title' => 'Fit', 'year_made' => '1820', 'district' => 'Atlantis', 'fuel' => 'steam']),
        [],
        carRow(['title' => 'Suzuki Alto 2015, call 0771234567', 'price' => '4850']),
    ]);

    $checked = uploadStock($file)->assertCreated();
    expect($checked->json('data'))->toMatchArray(['file_name' => 'stock.csv', 'format' => 'csv', 'status' => 'checked', 'total' => 3, 'ready' => 1, 'failed' => 2, 'created' => 0, 'ignored_columns' => ['Stock no']])
        ->and($checked->json('data.category.slug'))->toBe('cars')
        ->and($checked->json('data.rows.0'))->toMatchArray(['line' => 2, 'title' => 'Toyota Axio 2017, one owner', 'ok' => true, 'errors' => [], 'draft' => null])
        ->and(collect($checked->json('data.rows.1.errors'))->pluck('column')->all())->toBe(['title', 'district', 'year_made', 'fuel'])
        ->and($checked->json('data.rows.1.errors.2.label'))->toBe('Year of manufacture')
        // The empty line is left out, and the next row keeps its own line number.
        ->and($checked->json('data.rows.2.line'))->toBe(5)
        ->and(collect($checked->json('data.rows.2.errors'))->pluck('column')->all())->toBe(['title', 'price'])
        ->and(ListingDraft::query()->count())->toBe(0);

    $id = (string) $checked->json('data.id');
    $done = confirmStock($id)->assertOk();
    expect($done->json('data'))->toMatchArray(['status' => 'imported', 'total' => 3, 'ready' => 1, 'failed' => 2, 'created' => 1])
        ->and($done->json('data.imported_at'))->not->toBeNull();

    $draft = ListingDraft::query()->sole();
    expect($done->json('data.rows.0.draft'))->toBe($draft->public_id)
        ->and($draft->user_id)->toBe($this->member->id)
        ->and($draft->step)->toBe(2)
        ->and($draft->payload['attributes'])->toMatchArray(['condition' => 'used', 'vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'body_type' => 'saloon', 'year_made' => 2017, 'mileage_km' => 85000, 'fuel' => 'petrol', 'registered_owner' => true])
        ->and($draft->payload['details'])->toMatchArray(['title' => 'Toyota Axio 2017, one owner', 'price_minor' => 485_000_000, 'negotiable' => true])
        ->and($draft->payload['contact'])->toEqual(['phone_ids' => [$this->member->phones()->value('id')], 'whatsapp' => false])
        ->and(Listing::query()->count())->toBe(0);

    // The wizard takes it from there: only the photos are left.
    $shown = test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$draft->public_id}")->assertOk();
    expect($shown->json('data.missing'))->toBe(['photos'])
        ->and($shown->json('data.place.city.slug'))->toBe('angulana');

    $audit = AuditEntry::query()->where('action', 'business.import.created')->sole();
    expect($audit->after)->toMatchArray(['import' => $id, 'category' => 'cars', 'rows' => 3, 'drafts' => 1]);

    confirmStock($id)->assertConflict()->assertJsonPath('error.code', 'import_done');
    expect(ListingDraft::query()->count())->toBe(1)
        ->and(test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/imports')->assertOk()->json('data.0'))->toMatchArray(['id' => $id, 'created' => 1, 'rows' => null])
        ->and(test()->withHeaders(fromWebsite())->getJson("/api/v1/me/business/imports/{$id}")->assertOk()->json('data.rows'))->toHaveCount(3);
});

it('reads an Excel workbook, a file with semicolons, headings by their names, and a number with its unit', function (): void {
    $book = uploadStock(xlsxFile([CAR_HEADINGS, carRow(['price' => '4850000', 'mileage_km' => '85000'])]))->assertCreated();
    expect($book->json('data'))->toMatchArray(['format' => 'xlsx', 'total' => 1, 'ready' => 1, 'failed' => 0]);

    $land = uploadStock(csvFile([
        ['தலைப்பு', 'Description *', 'Price', 'District', 'Town', 'Land type', 'ඉඩමේ ප්‍රමාණය', 'price_basis', 'advertised_by'],
        ['Bare land near the Kandy road', 'Flat land with a clear deed, ten minutes from the town.', '1.2 crore', 'kandy', 'Peradeniya', '', '2 acres', '', ''],
    ], ';'), 'land-sale');
    $land->assertCreated();
    expect($land->json('data.ignored_columns'))->toBe([])
        ->and(collect($land->json('data.rows.0.errors'))->pluck('column')->all())->toBe(['land_type', 'price_basis', 'advertised_by']);
    // The size was read with its unit: nothing to fix there.
    expect(ImportRow::query()->latest('id')->firstOrFail()->cells)->toMatchArray(['land_size' => '2 acres', 'title' => 'Bare land near the Kandy road']);
});

it('refuses a file it cannot read, one with no rows, too many rows or no title column', function (): void {
    uploadStock(UploadedFile::fake()->createWithContent('stock.csv', "\xFF\xD8\xFF\xE0 not a table \x00\x01"))->assertStatus(422)->assertJsonPath('error.code', 'file_unreadable');
    uploadStock(csvFile([CAR_HEADINGS]))->assertStatus(422)->assertJsonPath('error.code', 'file_empty');
    uploadStock(csvFile([['price', 'district'], ['4850000', 'Colombo']]))->assertStatus(422)->assertJsonPath('error.code', 'file_no_title');

    config(['members.imports.max_rows' => 2]);
    uploadStock(csvFile([CAR_HEADINGS, carRow(), carRow(), carRow()]))->assertStatus(422)->assertJsonPath('error.code', 'file_too_long');
    uploadStock(csvFile([CAR_HEADINGS, carRow()]), 'no-such')->assertNotFound()->assertJsonPath('error.code', 'category_not_found');
    test()->withHeaders(fromWebsite())->postJson('/api/v1/me/business/imports', ['category' => 'cars', 'ad_type' => 'sell'])->assertStatus(422)->assertJsonPath('error.fields.file.0', fn (string $message): bool => $message !== '');

    expect(ImportJob::query()->count())->toBe(0);
});

it('is for the team of a verified business only, each member seeing their own files', function (): void {
    $id = (string) uploadStock(csvFile([CAR_HEADINGS, carRow()]))->assertCreated()->json('data.id');

    // A colleague does not see or use the owner's file.
    $agent = User::factory()->withPhone('+94771130002')->create();
    BusinessMember::query()->create(['business_id' => $this->business->id, 'user_id' => $agent->id, 'role' => 'agent', 'invited_by' => $this->member->id, 'created_at' => now()]);
    app('auth')->forgetGuards();
    test()->actingAs($agent);
    expect(test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/imports')->assertOk()->json('data'))->toBe([]);
    test()->withHeaders(fromWebsite())->getJson("/api/v1/me/business/imports/{$id}")->assertNotFound();
    confirmStock($id)->assertNotFound();

    // Someone in no team, and a business not verified.
    $stranger = User::factory()->withPhone('+94771130003')->create();
    app('auth')->forgetGuards();
    test()->actingAs($stranger);
    uploadStock(csvFile([CAR_HEADINGS, carRow()]))->assertNotFound()->assertJsonPath('error.code', 'no_team');
    importShop($stranger, 'pending');
    uploadStock(csvFile([CAR_HEADINGS, carRow()]))->assertConflict()->assertJsonPath('error.code', 'business_not_verified');

    config(['features.business_accounts.default' => false]);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/imports')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('deletes a file\'s rows after 30 days and the file after 12 months, and with the member\'s erasure; their copy lists it', function (): void {
    $id = (string) uploadStock(csvFile([CAR_HEADINGS, carRow()]))->assertCreated()->json('data.id');
    $job = ImportJob::query()->where('public_id', $id)->sole();

    expect(app(BusinessPersonalData::class)->export($this->member->id)['stock_files'])->toHaveCount(1)
        ->and(app(BusinessPersonalData::class)->export($this->member->id)['stock_files'][0])->toMatchArray(['id' => $id, 'file_name' => 'stock.csv', 'rows' => 1, 'drafts_made' => 0]);

    $rules = app(BusinessRetention::class)->rules();
    expect($rules['import_rows']())->toBe(0)->and($rules['import_jobs']())->toBe(0);

    ImportRow::query()->update(['created_at' => now()->subDays(31)]);
    $job->forceFill(['created_at' => now()->subDays(31)])->save();
    expect($rules['import_rows']())->toBe(1)
        ->and($rules['import_jobs']())->toBe(0)
        ->and(test()->withHeaders(fromWebsite())->getJson("/api/v1/me/business/imports/{$id}")->assertOk()->json('data.rows'))->toBe([]);

    $job->forceFill(['created_at' => now()->subMonths(13)])->save();
    expect($rules['import_jobs']())->toBe(1)->and(ImportJob::query()->count())->toBe(0);

    uploadStock(csvFile([CAR_HEADINGS, carRow()]))->assertCreated();
    app(BusinessPersonalData::class)->erase($this->member->id);
    expect(ImportJob::query()->count())->toBe(0)->and(ImportRow::query()->count())->toBe(0);
});

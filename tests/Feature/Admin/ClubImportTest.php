<?php

use App\Enums\ClubStatus;
use App\Enums\DataImportRowResult;
use App\Enums\DataImportStatus;
use App\Enums\RoleEnum;
use App\Jobs\Imports\ProcessClubImportJob;
use App\Jobs\TranslateModelJob;
use App\Models\Club;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $this->admin->syncTypeFromRoles();
});

/**
 * A club file as Excel writes it: a heading line, then one line per club.
 *
 * @param  list<array<string, string>>  $clubs
 */
function clubCsv(array $clubs, string $delimiter = ';'): string
{
    $headings = ['id', 'name', 'sport', 'street', 'postal_code', 'city', 'country', 'website', 'email', 'phone', 'instagram', 'number_of_courts', 'status', 'notes'];
    $handle = fopen('php://memory', 'r+');
    fputcsv($handle, $headings, $delimiter, '"', '');

    foreach ($clubs as $club) {
        fputcsv($handle, array_map(fn (string $heading): string => $club[$heading] ?? '', $headings), $delimiter, '"', '');
    }

    rewind($handle);

    return (string) stream_get_contents($handle);
}

/**
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function clubLine(array $overrides = []): array
{
    return ['name' => 'Padel Noord', 'sport' => 'padel', 'city' => 'Antwerpen', ...$overrides];
}

function uploadClubFile(string $content, string $name = 'clubs.csv'): TestResponse
{
    return test()
        ->actingAs(test()->admin)
        ->from(route('admin.clubs.imports.index', ['locale' => 'nl']))
        ->post(route('admin.clubs.imports.store', ['locale' => 'nl']), [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
}

/**
 * @param  list<array<string, string>>  $clubs
 */
function previewClubs(array $clubs): DataImport
{
    uploadClubFile(clubCsv($clubs))->assertSessionHasNoErrors();

    return DataImport::query()->latest('id')->firstOrFail();
}

function confirmClubImport(DataImport $import): DataImport
{
    test()
        ->actingAs(test()->admin)
        ->post(route('admin.clubs.imports.confirm', ['locale' => 'nl', 'dataImport' => $import->id]))
        ->assertRedirect();

    return $import->refresh();
}

function runClubImportBatch(DataImport $import): DataImport
{
    app()->call([new ProcessClubImportJob($import->id), 'handle']);

    return $import->refresh();
}

/**
 * @return list<string>
 */
function clubRowErrors(DataImport $import, int $line = 2): array
{
    return array_column((array) $import->rows()->where('line_number', $line)->firstOrFail()->errors, 'code');
}

test('uploading a file previews it without touching the clubs', function () {
    $import = previewClubs([clubLine(), clubLine(['name' => 'Padel Zuid'])]);

    expect($import->status)->toBe(DataImportStatus::Ready)
        ->and($import->actionable_rows)->toBe(2)
        ->and($import->meta['create_rows'])->toBe(2)
        ->and($import->user_id)->toBe($this->admin->id)
        ->and(Club::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('imports'))->toBe([]);

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.imports.show', ['locale' => 'nl', 'dataImport' => $import->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/clubs/import')
            ->where('dataImport.status', 'ready')
            ->has('rows.data', 2)
            ->where('rows.data.0.line', 2)
            ->where('rows.data.0.action', 'create')
        );
});

test('confirming creates hidden draft clubs with every detail', function () {
    Queue::fake([TranslateModelJob::class]);

    $import = confirmClubImport(previewClubs([clubLine([
        'sport' => 'both',
        'street' => 'Noordlaan 1',
        'postal_code' => '2030',
        'country' => 'België',
        'website' => 'www.padelnoord.be',
        'email' => 'info@padelnoord.be',
        'phone' => '+32470123456',
        'instagram' => '@padelnoord',
        'number_of_courts' => '6',
        'status' => 'Contacted',
        'notes' => 'Call on Monday',
    ])]));

    $club = Club::query()->sole();

    expect($import->status)->toBe(DataImportStatus::Completed)
        ->and($import->created_count)->toBe(1)
        ->and($import->active_key)->toBeNull()
        ->and($club->only(['name', 'sports', 'street', 'postal_code', 'city', 'country', 'website', 'email', 'phone', 'instagram', 'number_of_courts', 'outreach_status', 'notes']))
        ->toBe([
            'name' => 'Padel Noord',
            'sports' => ['padel', 'tennis'],
            'street' => 'Noordlaan 1',
            'postal_code' => '2030',
            'city' => 'Antwerpen',
            'country' => 'BE',
            'website' => 'https://www.padelnoord.be',
            'email' => 'info@padelnoord.be',
            'phone' => '+32470123456',
            'instagram' => 'padelnoord',
            'number_of_courts' => 6,
            'outreach_status' => 'Contacted',
            'notes' => 'Call on Monday',
        ])
        ->and($club->slug)->toBe('padel-noord')
        ->and($club->status)->toBe(ClubStatus::Draft)
        ->and([$club->is_partner, $club->show_on_corner_page, $club->has_corner, $club->corner_published])
        ->toBe([false, false, false, false]);

    Queue::assertNothingPushed();
});

test('a club with the same name and city is updated, not added again', function () {
    $club = Club::factory()->partner()->create([
        'name' => 'Padel Liège',
        'city' => 'Antwerp',
        'street' => 'Old street 1',
        'website' => 'https://keep.example.be',
        'show_on_corner_page' => true,
    ]);

    $import = confirmClubImport(previewClubs([clubLine([
        'name' => 'PADEL LIEGE',
        'city' => 'Antwerpen',
        'street' => 'New street 2',
        'sport' => 'tennis',
    ])]));

    $club->refresh();

    expect($import->updated_count)->toBe(1)
        ->and(Club::query()->count())->toBe(1)
        ->and($club->street)->toBe('New street 2')
        ->and($club->sports)->toBe(['tennis'])
        ->and($club->name)->toBe('Padel Liège')
        ->and($club->city)->toBe('Antwerp')
        ->and($club->website)->toBe('https://keep.example.be')
        ->and($club->status)->toBe(ClubStatus::Approved)
        ->and($club->is_partner)->toBeTrue()
        ->and($club->show_on_corner_page)->toBeTrue();
});

test('the preview marks changes to published clubs', function () {
    Club::factory()->create(['name' => 'Padel Noord', 'city' => 'Antwerpen']);

    $import = previewClubs([clubLine(['notes' => 'Visited'])]);
    $row = $import->rows()->sole();

    expect($row->action->value)->toBe('update')
        ->and($row->meta['changes'])->toContain('notes')
        ->and($row->meta['live'])->toBeTrue()
        ->and($import->meta['live_rows'])->toBe(1);
});

test('an exported id renames the club', function () {
    $club = Club::factory()->create(['name' => 'Padel Noord', 'city' => 'Antwerpen']);

    confirmClubImport(previewClubs([clubLine(['id' => (string) $club->id, 'name' => 'Padel Noord Club', 'sport' => ''])]));

    expect(Club::query()->count())->toBe(1)
        ->and($club->fresh()->name)->toBe('Padel Noord Club');
});

test('a file that changes nothing completes at once', function () {
    $club = Club::factory()->create(['name' => 'Padel Noord', 'city' => 'Antwerpen', 'sports' => ['padel']]);

    $import = previewClubs([clubLine(['id' => (string) $club->id])]);

    expect($import->status)->toBe(DataImportStatus::Completed)
        ->and($import->unchanged_count)->toBe(1)
        ->and($import->active_key)->toBeNull();
});

test('only one club import can be open at a time', function () {
    $first = previewClubs([clubLine()]);

    uploadClubFile(clubCsv([clubLine(['name' => 'Padel Zuid'])]))->assertSessionHasErrors('file');

    expect(DataImport::query()->count())->toBe(1);

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.imports.index', ['locale' => 'nl']))
        ->assertRedirect(route('admin.clubs.imports.show', ['locale' => 'nl', 'dataImport' => $first->id]));
});

test('a new import can start once the previous one ended', function (string $ending) {
    $first = previewClubs([clubLine()]);

    $ending === 'confirm'
        ? confirmClubImport($first)
        : $this->actingAs($this->admin)
            ->post(route('admin.clubs.imports.cancel', ['locale' => 'nl', 'dataImport' => $first->id]));

    $second = previewClubs([clubLine(['name' => 'Padel Zuid'])]);

    expect($second->id)->not->toBe($first->id)
        ->and($second->status)->toBe(DataImportStatus::Ready);
})->with(['confirm', 'cancel']);

test('confirming twice queues the import once', function () {
    $import = previewClubs([clubLine()]);
    Queue::fake([ProcessClubImportJob::class]);

    confirmClubImport($import);
    confirmClubImport($import);

    Queue::assertPushed(ProcessClubImportJob::class, 1);
    expect($import->fresh()->status)->toBe(DataImportStatus::Queued);
});

test('a large import runs in batches and never writes a row twice', function () {
    $import = previewClubs(array_map(
        fn (int $number): array => clubLine(['name' => "Padel {$number}"]),
        range(1, 150),
    ));
    Queue::fake([ProcessClubImportJob::class]);
    confirmClubImport($import);

    $import = runClubImportBatch($import);

    expect($import->status)->toBe(DataImportStatus::Processing)
        ->and($import->processed_rows)->toBe(100)
        ->and($import->progressPercentage())->toBe(66)
        ->and(Club::query()->count())->toBe(100);

    $import = runClubImportBatch($import);

    expect($import->status)->toBe(DataImportStatus::Completed)
        ->and($import->created_count)->toBe(150);

    runClubImportBatch($import);

    expect(Club::query()->count())->toBe(150);
    Queue::assertPushed(ProcessClubImportJob::class, 2);
});

test('cancelling stops the next batch and keeps what was imported', function () {
    $import = previewClubs(array_map(
        fn (int $number): array => clubLine(['name' => "Padel {$number}"]),
        range(1, 120),
    ));
    Queue::fake([ProcessClubImportJob::class]);
    runClubImportBatch(confirmClubImport($import));

    $this->actingAs($this->admin)
        ->post(route('admin.clubs.imports.cancel', ['locale' => 'nl', 'dataImport' => $import->id]));
    $import = runClubImportBatch($import);

    expect($import->status)->toBe(DataImportStatus::Cancelled)
        ->and(Club::query()->count())->toBe(100);
});

test('a job that gives up frees the place', function () {
    $import = DataImport::factory()->status(DataImportStatus::Processing)->create();

    (new ProcessClubImportJob($import->id))->failed(new RuntimeException('gone'));

    expect($import->fresh()->status)->toBe(DataImportStatus::Failed)
        ->and($import->fresh()->failure_reason)->toBe('interrupted')
        ->and($import->fresh()->active_key)->toBeNull();
});

test('abandoned and stalled imports are released', function (DataImportStatus $status, int $minutes, DataImportStatus $expected) {
    $import = DataImport::factory()->status($status)->create(['heartbeat_at' => now()->subMinutes($minutes)]);

    $this->artisan('imports:release-stale')->assertSuccessful();

    expect($import->fresh()->status)->toBe($expected);
})->with([
    'fresh preview' => [DataImportStatus::Ready, 59, DataImportStatus::Ready],
    'abandoned preview' => [DataImportStatus::Ready, 61, DataImportStatus::Expired],
    'slow batch' => [DataImportStatus::Processing, 14, DataImportStatus::Processing],
    'dead batch' => [DataImportStatus::Processing, 16, DataImportStatus::Failed],
    'never picked up' => [DataImportStatus::Queued, 16, DataImportStatus::Failed],
    'dead check' => [DataImportStatus::Validating, 16, DataImportStatus::Failed],
]);

test('a stalled import does not block the next upload', function () {
    DataImport::factory()->status(DataImportStatus::Processing)->create(['heartbeat_at' => now()->subHour()]);

    expect(previewClubs([clubLine()])->status)->toBe(DataImportStatus::Ready);
});

test('rows with contact details are deleted after a month', function () {
    $old = DataImport::factory()->status(DataImportStatus::Completed)->create(['finished_at' => now()->subDays(31)]);
    $recent = DataImport::factory()->status(DataImportStatus::Completed)->create(['finished_at' => now()->subDays(29)]);
    DataImportRow::factory()->for($old)->create();
    DataImportRow::factory()->for($recent)->create();

    $this->artisan('imports:release-stale')->assertSuccessful();

    expect($old->rows()->count())->toBe(0)
        ->and($recent->rows()->count())->toBe(1);
});

test('csv files from different computers read the same', function (string $delimiter, string $encoding, string $prefix) {
    $csv = clubCsv([clubLine([
        'name' => 'Padel Liège Noël',
        'city' => 'Liège',
        'postal_code' => '06000',
        'phone' => '+32470123456',
        'notes' => 'Folder C:\\padel\\',
    ])], $delimiter);

    uploadClubFile($prefix.mb_convert_encoding($csv, $encoding, 'UTF-8'))->assertSessionHasNoErrors();
    confirmClubImport(DataImport::query()->sole());

    $club = Club::query()->sole();

    expect($club->name)->toBe('Padel Liège Noël')
        ->and($club->postal_code)->toBe('06000')
        ->and($club->phone)->toBe('+32470123456')
        ->and($club->notes)->toBe('Folder C:\\padel\\');
})->with([
    'semicolon, UTF-8' => [';', 'UTF-8', ''],
    'comma, UTF-8' => [',', 'UTF-8', ''],
    'tab, UTF-8' => ["\t", 'UTF-8', ''],
    'semicolon, UTF-8 with BOM' => [';', 'UTF-8', "\xEF\xBB\xBF"],
    'semicolon, Windows-1252' => [';', 'Windows-1252', ''],
]);

test('an Excel workbook is read from its first sheet', function () {
    $workbook = new Spreadsheet;
    $workbook->getActiveSheet()->fromArray([
        ['Name', 'Sport', 'City', 'Postal Code', 'Number of courts', 'Phone', 'Region'],
        ['Padel Noord', 'padel', 'Gent', 9000, 4, null, 'East'],
        [null, null, null, null, null, null, null],
        ['=CONCATENATE("Padel ","Zuid")', 'tennis', 'Gent', 9000, null, null, null],
    ]);
    // A cell formatted as text, as the template does for phone numbers.
    $workbook->getActiveSheet()->setCellValueExplicit('F2', '+32470123456', DataType::TYPE_STRING);
    $workbook->createSheet()->fromArray([['name', 'sport', 'city'], ['Not a club', 'padel', 'Gent']]);
    $path = tempnam(sys_get_temp_dir(), 'clubs');
    (new Xlsx($workbook))->save($path);

    uploadClubFile((string) file_get_contents($path), 'clubs.xlsx')->assertSessionHasNoErrors();
    unlink($path);

    $import = DataImport::query()->sole();

    expect($import->rows()->orderBy('line_number')->pluck('line_number')->all())->toBe([2, 4])
        ->and($import->meta['ignored_columns'])->toBe(['region']);

    confirmClubImport($import);

    expect(Club::query()->orderBy('name')->pluck('name')->all())->toBe(['Padel Noord', 'Padel Zuid'])
        ->and(Club::query()->where('name', 'Padel Noord')->sole()->only(['postal_code', 'number_of_courts', 'phone']))
        ->toBe(['postal_code' => '9000', 'number_of_courts' => 4, 'phone' => '+32470123456']);
});

/**
 * @param  Closure(Spreadsheet): void  $fill
 */
function uploadClubWorkbook(Closure $fill, bool $storeResults = true): DataImport
{
    $workbook = new Spreadsheet;
    $workbook->getActiveSheet()->fromArray([['name', 'sport', 'city', 'notes']]);
    $fill($workbook);
    $path = tempnam(sys_get_temp_dir(), 'clubs');
    (new Xlsx($workbook))->save($path);

    if (! $storeResults) {
        // Some programs save the formula and leave its result out.
        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->addFromString('xl/worksheets/sheet1.xml', (string) preg_replace('#(</f>)<v>[^<]*</v>#', '$1', $sheet));
        $zip->close();
    }

    uploadClubFile((string) file_get_contents($path), 'clubs.xlsx')->assertSessionHasNoErrors();
    unlink($path);

    return DataImport::query()->latest('id')->firstOrFail();
}

test('a formula the file holds no result for is not guessed', function () {
    $import = uploadClubWorkbook(function (Spreadsheet $workbook): void {
        $workbook->getActiveSheet()->fromArray(['=_xlfn.XLOOKUP("a",E1:E2,E1:E2)', 'padel', 'Gent'], null, 'A2');
    }, storeResults: false);

    expect(clubRowErrors($import))->toBe(['formula'])
        ->and(Club::query()->count())->toBe(0);
});

test('a failed formula or an error value is not imported as text', function (string $cell) {
    $import = uploadClubWorkbook(function (Spreadsheet $workbook) use ($cell): void {
        $workbook->getActiveSheet()->fromArray(['Padel', 'padel', 'Gent', $cell], null, 'A2');
    });

    expect(clubRowErrors($import))->toBe(['formula']);
})->with([
    'division by zero' => '=1/0',
    'broken reference' => '=#REF!',
    'error typed as value' => '#N/A',
]);

test('a spreadsheet error in a CSV file is not imported as text', function () {
    $import = previewClubs([clubLine(['city' => '#REF!'])]);

    expect(clubRowErrors($import))->toBe(['formula']);
});

test('a text cell that starts with an equals sign is kept', function () {
    $import = uploadClubWorkbook(function (Spreadsheet $workbook): void {
        $workbook->getActiveSheet()->fromArray(['Padel', 'padel', 'Gent'], null, 'A2');
        $workbook->getActiveSheet()->setCellValueExplicit('D2', '= bring own rackets', DataType::TYPE_STRING);
    });

    confirmClubImport($import);

    expect(Club::query()->sole()->notes)->toBe('= bring own rackets');
});

test('other common spellings of a column name are read', function () {
    uploadClubFile("name;sports;city;Postcode;E-mail\nPadel Noord;padel;Gent;9000;info@noord.be\n")
        ->assertSessionHasNoErrors();
    $import = confirmClubImport(DataImport::query()->sole());

    expect($import->meta['ignored_columns'])->toBe([])
        ->and(Club::query()->sole()->only(['postal_code', 'email']))
        ->toBe(['postal_code' => '9000', 'email' => 'info@noord.be']);
});

test('a row that cannot be imported says why', function (array $cells, string $error) {
    $import = previewClubs([clubLine($cells)]);

    expect(clubRowErrors($import))->toBe([$error])
        ->and($import->error_count)->toBe(1);
})->with([
    'no name' => [['name' => ''], 'name_required'],
    'no city' => [['city' => ''], 'city_required'],
    'new club without sport' => [['sport' => ''], 'sport_required'],
    'bad email' => [['email' => 'info@'], 'email_invalid'],
    'formula' => [['notes' => '=1+1'], 'formula'],
    'id is not a number' => [['id' => 'abc'], 'id_invalid'],
    'id from nowhere' => [['id' => '999999'], 'unknown_id'],
]);

test('an id of another club is not trusted', function () {
    $club = Club::factory()->create(['name' => 'Tennis Meuse', 'city' => 'Luik']);

    expect(clubRowErrors(previewClubs([clubLine(['id' => (string) $club->id])])))->toBe(['id_mismatch']);
});

test('two clubs with the same name and city make the row ambiguous', function () {
    Club::factory()->create(['name' => 'Padel Noord', 'slug' => 'a', 'city' => 'Antwerp']);
    Club::factory()->create(['name' => 'Padel Noord', 'slug' => 'b', 'city' => 'Anvers']);

    expect(clubRowErrors(previewClubs([clubLine()])))->toBe(['ambiguous_match']);
});

test('the same club twice in a file is imported once', function () {
    $import = previewClubs([
        clubLine(['city' => 'Antwerpen']),
        clubLine(['name' => 'padel-noord', 'city' => 'Antwerp']),
    ]);

    expect(clubRowErrors($import, 3))->toBe(['duplicate_in_file'])
        ->and($import->rows()->where('line_number', 3)->sole()->errors[0]['parameters'])->toBe(['line' => 2]);

    confirmClubImport($import);

    expect(Club::query()->count())->toBe(1);
});

test('the preview shows readable messages and warnings', function () {
    $import = previewClubs([
        clubLine(['email' => 'info@']),
        clubLine(['name' => 'Padel Zuid', 'phone' => '32470123456']),
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.imports.show', ['locale' => 'nl', 'dataImport' => $import->id, 'filter' => 'error']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'error')
            ->has('rows.data', 1)
            ->where('rows.data.0.errors.0', 'Dit is geen geldig e-mailadres.')
        );

    expect($import->rows()->where('line_number', 3)->sole()->meta['warnings'])->toBe(['phone_without_prefix']);
});

test('a club removed after the preview is not recreated under its id', function () {
    $club = Club::factory()->create(['name' => 'Padel Noord', 'city' => 'Antwerpen']);
    $import = previewClubs([clubLine(['id' => (string) $club->id, 'notes' => 'Visited'])]);
    $club->delete();

    $import = confirmClubImport($import);

    expect($import->failed_count)->toBe(1)
        ->and($import->rows()->sole()->result)->toBe(DataImportRowResult::Failed)
        ->and(Club::query()->count())->toBe(0);
});

test('a club added after the preview is updated instead of duplicated', function () {
    $import = previewClubs([clubLine(['notes' => 'From the file'])]);
    Club::factory()->create(['name' => 'Padel Noord', 'city' => 'Antwerpen']);

    $import = confirmClubImport($import);

    expect($import->updated_count)->toBe(1)
        ->and(Club::query()->sole()->notes)->toBe('From the file');
});

test('a file that cannot be used fails and frees the place', function (string $name, Closure $content, string $reason) {
    uploadClubFile($content(), $name)->assertSessionHasNoErrors();

    $import = DataImport::query()->sole();

    expect($import->status)->toBe(DataImportStatus::Failed)
        ->and($import->failure_reason)->toBe($reason)
        ->and($import->active_key)->toBeNull()
        ->and(Storage::disk('local')->allFiles('imports'))->toBe([]);
})->with([
    'missing columns' => ['clubs.csv', fn () => "name;phone\nPadel;1\n", 'missing_columns'],
    'headings only' => ['clubs.csv', fn () => "name;sport;city\n", 'empty_file'],
    'not a workbook' => ['clubs.xlsx', fn () => 'plain text', 'unreadable_file'],
    'too many rows' => ['clubs.csv', fn () => "name;sport;city\n".str_repeat("Padel;padel;Gent\n", 5001), 'too_many_rows'],
]);

test('only spreadsheet files up to 5 MB are accepted', function (UploadedFile $file) {
    $this->actingAs($this->admin)
        ->post(route('admin.clubs.imports.store', ['locale' => 'nl']), ['file' => $file])
        ->assertSessionHasErrors('file');

    expect(DataImport::query()->count())->toBe(0);
})->with([
    'old Excel format' => fn () => UploadedFile::fake()->create('clubs.xls', 10),
    'document' => fn () => UploadedFile::fake()->create('clubs.pdf', 10),
    'too large' => fn () => UploadedFile::fake()->create('clubs.csv', 5121),
]);

test('staff without club access cannot import', function () {
    config(['maison.admin_type_grants_all_permissions' => false]);
    $staff = User::factory()->admin()->create();
    $import = DataImport::factory()->create();

    $this->actingAs($staff)
        ->get(route('admin.clubs.imports.index', ['locale' => 'nl']))
        ->assertForbidden();
    $this->actingAs($staff)
        ->post(route('admin.clubs.imports.confirm', ['locale' => 'nl', 'dataImport' => $import->id]))
        ->assertForbidden();
    $this->actingAs(User::factory()->create())
        ->post(route('admin.clubs.imports.store', ['locale' => 'nl']))
        ->assertForbidden();
});

test('an import of another type is not a club import', function () {
    $import = DataImport::factory()->create(['type' => 'products', 'active_key' => 'products']);

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.imports.show', ['locale' => 'nl', 'dataImport' => $import->id]))
        ->assertNotFound();
});

test('the club list links to the import that is running', function () {
    $import = DataImport::factory()->status(DataImportStatus::Processing)->create([
        'actionable_rows' => 200,
        'processed_rows' => 50,
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.index', ['locale' => 'nl']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeImport.id', $import->id)
            ->where('activeImport.progress', 25)
        );
});

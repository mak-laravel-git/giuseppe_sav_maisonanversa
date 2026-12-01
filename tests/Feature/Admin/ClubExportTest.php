<?php

use App\Enums\ClubStatus;
use App\Enums\DataExportStatus;
use App\Enums\DataImportStatus;
use App\Enums\RoleEnum;
use App\Jobs\Exports\ExportClubsJob;
use App\Models\Club;
use App\Models\DataExport;
use App\Models\DataImport;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Export\DataExportManager;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $this->admin->syncTypeFromRoles();
});

/**
 * Clubs as they really are in the database, including values an import would
 * not accept for a new club.
 */
function awkwardClubs(): void
{
    Club::factory()->create([
        'name' => 'Padel Liège',
        'city' => 'Liège',
        'sports' => ['padel', 'tennis'],
        'postal_code' => '0612',
        'website' => 'https://padel.example.be',
        'email' => 'info@padel.example.be',
        'phone' => '+32 470 12 34 56',
        'instagram' => 'padel.liege',
        'number_of_courts' => 0,
        'outreach_status' => '- call back',
        'notes' => "=not a formula\nsecond line; with a \"quote\" and a \\",
        'status' => ClubStatus::Draft,
    ]);
    Club::factory()->pending()->create(['name' => 'No City Club', 'city' => null, 'postal_code' => null, 'street' => null]);
    Club::factory()->create(['name' => 'Twin', 'slug' => 'twin', 'city' => 'Gent', 'phone' => 'ask at the desk', 'country' => 'Belgium']);
    Club::factory()->create(['name' => 'Twin', 'slug' => 'twin-2', 'city' => 'Gent']);
}

function downloadClubFile(string $route, array $parameters = []): string
{
    /** @var TestResponse<BinaryFileResponse> $response */
    $response = test()
        ->actingAs(test()->admin)
        ->get(route($route, ['locale' => 'nl', ...$parameters]))
        ->assertOk();

    return $response->baseResponse->getFile()->getPathname();
}

function requestExport(string $format = 'xlsx'): TestResponse
{
    return test()
        ->actingAs(test()->admin)
        ->post(route('admin.clubs.exports.store', ['locale' => 'nl']), ['format' => $format]);
}

function exportUrl(DataExport $export): string
{
    return route('admin.clubs.exports.download', ['locale' => 'nl', 'dataExport' => $export->id]);
}

/** The queue runs inline in tests, so the file is ready right after asking. */
function downloadExport(string $format = 'xlsx'): string
{
    requestExport($format)->assertSessionHasNoErrors();
    $export = DataExport::query()->latest('id')->firstOrFail();

    $content = test()
        ->get(exportUrl($export))
        ->assertOk()
        ->assertDownload($export->downloadName())
        ->streamedContent();

    $path = (string) tempnam(sys_get_temp_dir(), 'export');
    file_put_contents($path, $content);

    return $path;
}

function importDownloadedFile(string $path, string $name): DataImport
{
    test()
        ->actingAs(test()->admin)
        ->post(route('admin.clubs.imports.store', ['locale' => 'nl']), [
            'file' => UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path)),
        ])
        ->assertSessionHasNoErrors();

    return DataImport::query()->latest('id')->firstOrFail();
}

test('an exported file imports again without changing anything', function (string $format) {
    awkwardClubs();
    $before = Club::query()->orderBy('id')->get()->map->getAttributes()->all();

    $import = importDownloadedFile(downloadExport($format), "clubs.{$format}");

    expect($import->rows()->pluck('errors')->filter()->all())->toBe([])
        ->and($import->status)->toBe(DataImportStatus::Completed)
        ->and($import->unchanged_count)->toBe(4)
        ->and(Club::query()->orderBy('id')->get()->map->getAttributes()->all())->toBe($before);
})->with(['Excel' => 'xlsx', 'CSV' => 'csv']);

test('the Excel export holds every club as text, without merged ones', function () {
    awkwardClubs();
    Club::factory()->create(['name' => 'Gone', 'status' => ClubStatus::Merged]);

    $sheet = IOFactory::load(downloadExport())->getActiveSheet();
    // The rows below the data are only formatted.
    $rows = array_values(array_filter($sheet->toArray(null, false, false), fn (array $row): bool => $row[1] !== null));

    expect($rows[0])->toBe(['id', 'name', 'sport', 'street', 'postal_code', 'city', 'country', 'website', 'email', 'phone', 'instagram', 'number_of_courts', 'status', 'notes', 'visibility'])
        ->and(array_column(array_slice($rows, 1), 1))->toBe(['No City Club', 'Padel Liège', 'Twin', 'Twin'])
        ->and($sheet->getCell('J3')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('J3')->getValue())->toBe('+32 470 12 34 56')
        ->and($sheet->getCell('N3')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($rows[2][2])->toBe('both')
        ->and($rows[2][14])->toBe('draft')
        // Postal codes and phone numbers typed later stay text, also below the data.
        ->and($sheet->getStyle('E500')->getNumberFormat()->getFormatCode())->toBe('@')
        ->and($sheet->getStyle('J500')->getNumberFormat()->getFormatCode())->toBe('@');
});

test('the CSV export opens in Belgian Excel and runs no formulas', function () {
    Club::factory()->create(['name' => '=HYPERLINK("https://evil.example")', 'city' => 'Gent', 'phone' => '+32470123456']);

    $content = (string) file_get_contents(downloadExport('csv'));

    expect($content)->toStartWith("\xEF\xBB\xBF")
        ->toContain('"id";"name";"sport"')
        ->toContain('"\'=HYPERLINK(""https://evil.example"")"')
        ->toContain('"\'+32470123456"');
});

test('asking for an export hands it to the queue', function () {
    Queue::fake([ExportClubsJob::class]);

    requestExport('csv')->assertRedirect();

    $export = DataExport::query()->sole();

    expect($export->status)->toBe(DataExportStatus::Queued)
        ->and($export->format)->toBe('csv')
        ->and($export->user_id)->toBe($this->admin->id)
        ->and(Storage::disk('local')->files('exports'))->toBe([]);
    Queue::assertPushed(ExportClubsJob::class, fn (ExportClubsJob $job): bool => $job->exportId === $export->id);
});

test('the same file is not queued twice while it is being prepared', function () {
    Queue::fake([ExportClubsJob::class]);

    requestExport('xlsx');
    requestExport('xlsx');
    requestExport('csv');

    expect(DataExport::query()->orderBy('id')->pluck('format')->all())->toBe(['xlsx', 'csv']);
    Queue::assertPushed(ExportClubsJob::class, 2);
});

test('an unknown export format is refused', function () {
    requestExport('pdf')->assertSessionHasErrors('format');

    expect(DataExport::query()->count())->toBe(0);
});

test('only the person who asked is notified, with a link to the file', function () {
    User::factory()->admin()->create();
    Club::factory()->count(2)->create();

    requestExport();

    $export = DataExport::query()->sole();
    $notification = UserNotification::query()->with('notification')->sole();

    expect($export->status)->toBe(DataExportStatus::Completed)
        ->and($export->row_count)->toBe(2)
        ->and($export->active_key)->toBeNull()
        ->and($notification->user_id)->toBe($this->admin->id)
        ->and($notification->notification->title)->toBe('Your club export is ready')
        ->and($notification->notification->data['link_url'])->toBe("/nl/admin/clubs/exports/{$export->id}");
});

test('another administrator cannot download my export', function () {
    requestExport();
    $other = User::factory()->admin()->create();
    $other->assignRole(RoleEnum::SUPER_ADMIN->value);
    $other->syncTypeFromRoles();

    $this->actingAs($other)
        ->get(exportUrl(DataExport::query()->sole()))
        ->assertNotFound();
});

test('a file past its 24 hours is no longer downloaded', function () {
    requestExport();
    $export = DataExport::query()->sole();

    $this->travel(25)->hours();

    $this->get(exportUrl($export))
        ->assertRedirect(route('admin.clubs.index', ['locale' => 'nl']));
});

test('the clean up deletes files after 24 hours and not before', function () {
    requestExport();
    $export = DataExport::query()->sole();
    $path = (string) $export->file_path;

    $this->travel(23)->hours();
    $this->artisan('exports:prune')->assertSuccessful();
    Storage::disk('local')->assertExists($path);

    $this->travel(2)->hours();
    $this->artisan('exports:prune')->assertSuccessful();
    Storage::disk('local')->assertMissing($path);

    expect($export->refresh()->status)->toBe(DataExportStatus::Expired)
        ->and($export->file_path)->toBeNull();
});

test('an export that no worker picks up fails and can be asked again', function () {
    Queue::fake([ExportClubsJob::class]);
    requestExport();

    $this->travel(DataExportManager::STALLED_MINUTES + 1)->minutes();
    $this->artisan('exports:prune')->assertSuccessful();
    requestExport();

    expect(DataExport::query()->orderBy('id')->get()->pluck('status')->all())
        ->toBe([DataExportStatus::Failed, DataExportStatus::Queued])
        ->and(UserNotification::query()->with('notification')->sole()->notification->title)
        ->toBe('Your club export failed');
});

test('a job that gives up marks the export as failed', function () {
    $export = DataExport::factory()->for($this->admin)->create();

    (new ExportClubsJob($export->id))->failed(new RuntimeException('Disk full'));

    expect($export->refresh()->status)->toBe(DataExportStatus::Failed)
        ->and(UserNotification::query()->sole()->user_id)->toBe($this->admin->id);
});

test('a late job leaves an ended export alone', function () {
    $export = DataExport::factory()->for($this->admin)->create(['status' => DataExportStatus::Failed]);

    ExportClubsJob::dispatchSync($export->id);

    expect($export->refresh()->status)->toBe(DataExportStatus::Failed)
        ->and(Storage::disk('local')->files('exports'))->toBe([]);
});

test('the clubs page lists only my own current exports', function () {
    DataExport::factory()->completed()->create();
    DataExport::factory()->completed()->for($this->admin)->create(['format' => 'csv', 'status' => DataExportStatus::Expired]);
    $mine = DataExport::factory()->completed()->for($this->admin)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.index', ['locale' => 'nl']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('exports', 1)
            ->where('exports.0.id', $mine->id)
            ->where('exports.0.is_downloadable', true));
});

test('the filled in template can be imported', function () {
    $path = downloadClubFile('admin.clubs.imports.template');
    $workbook = IOFactory::load($path);
    $sheet = $workbook->getSheet(0);

    expect($sheet->toArray()[0])->not->toContain('id')
        ->and($sheet->getStyle('D2')->getNumberFormat()->getFormatCode())->toBe('@')
        ->and($workbook->getSheetCount())->toBe(2);

    $sheet->fromArray(['Padel Noord', 'padel', null, null, 'Gent'], null, 'A2');
    $filled = tempnam(sys_get_temp_dir(), 'filled');
    (new Xlsx($workbook))->save($filled);

    $import = importDownloadedFile($filled, 'clubs.xlsx');
    unlink($filled);

    expect($import->status)->toBe(DataImportStatus::Ready)
        ->and($import->total_rows)->toBe(1)
        ->and($import->meta['ignored_columns'])->toBe([]);
});

test('a sample file imports as three new clubs without problems', function (string $format) {
    $import = importDownloadedFile(
        downloadClubFile('admin.clubs.imports.sample', ['format' => $format]),
        "sample.{$format}",
    );

    expect($import->status)->toBe(DataImportStatus::Ready)
        ->and($import->meta['create_rows'])->toBe(3)
        ->and($import->error_count)->toBe(0)
        ->and($import->meta['ignored_columns'])->toBe([])
        ->and($import->rows()->get()->pluck('meta.warnings')->flatten()->all())->toBe([])
        // Looking at a sample creates nothing until somebody confirms.
        ->and(Club::query()->count())->toBe(0);
})->with(['Excel' => 'xlsx', 'CSV' => 'csv']);

test('an empty template is reported as empty', function () {
    $import = importDownloadedFile(downloadClubFile('admin.clubs.imports.template'), 'clubs.xlsx');

    expect($import->failure_reason)->toBe('empty_file');
});

test('the error report lists the rejected rows with the reason', function () {
    $path = tempnam(sys_get_temp_dir(), 'errors');
    file_put_contents($path, "name;sport;city\nGood;padel;Gent\nBad;golf;Gent\n");
    $import = importDownloadedFile($path, 'clubs.csv');
    unlink($path);

    $report = IOFactory::load(downloadClubFile('admin.clubs.imports.errors', ['dataImport' => $import->id]))
        ->getActiveSheet()
        ->toArray();

    expect($report)->toBe([
        ['Regel', 'Naam', 'Stad', 'Probleem'],
        ['3', 'Bad', 'Gent', 'Sport moet padel, tennis of both zijn.'],
    ]);
});

test('staff without club access cannot ask for an export', function () {
    config(['maison.admin_type_grants_all_permissions' => false]);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.clubs.exports.store', ['locale' => 'nl']), ['format' => 'xlsx'])
        ->assertForbidden();

    expect(DataExport::query()->count())->toBe(0);
});

test('staff without club access cannot download club data', function (string $route) {
    config(['maison.admin_type_grants_all_permissions' => false]);
    $parameters = ['locale' => 'nl', ...match ($route) {
        'admin.clubs.imports.errors' => ['dataImport' => DataImport::factory()->create()->id],
        'admin.clubs.exports.download' => ['dataExport' => DataExport::factory()->completed()->create()->id],
        default => [],
    }];

    $this->actingAs(User::factory()->admin()->create())
        ->get(route($route, $parameters))
        ->assertForbidden();
})->with([
    'admin.clubs.exports.download',
    'admin.clubs.imports.template',
    'admin.clubs.imports.sample',
    'admin.clubs.imports.errors',
]);

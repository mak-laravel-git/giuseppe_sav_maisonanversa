<?php

use App\Enums\ClubStatus;
use App\Enums\DataImportStatus;
use App\Enums\RoleEnum;
use App\Models\Club;
use App\Models\DataImport;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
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

test('an exported file imports again without changing anything', function (array $parameters, string $name) {
    awkwardClubs();
    $before = Club::query()->orderBy('id')->get()->map->getAttributes()->all();

    $import = importDownloadedFile(downloadClubFile('admin.clubs.exports.download', $parameters), $name);

    expect($import->rows()->pluck('errors')->filter()->all())->toBe([])
        ->and($import->status)->toBe(DataImportStatus::Completed)
        ->and($import->unchanged_count)->toBe(4)
        ->and(Club::query()->orderBy('id')->get()->map->getAttributes()->all())->toBe($before);
})->with([
    'Excel' => [[], 'clubs.xlsx'],
    'CSV' => [['format' => 'csv'], 'clubs.csv'],
]);

test('the Excel export holds every club as text, without merged ones', function () {
    awkwardClubs();
    Club::factory()->create(['name' => 'Gone', 'status' => ClubStatus::Merged]);

    $sheet = IOFactory::load(downloadClubFile('admin.clubs.exports.download'))->getActiveSheet();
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

    $content = (string) file_get_contents(downloadClubFile('admin.clubs.exports.download', ['format' => 'csv']));

    expect($content)->toStartWith("\xEF\xBB\xBF")
        ->toContain('"id";"name";"sport"')
        ->toContain('"\'=HYPERLINK(""https://evil.example"")"')
        ->toContain('"\'+32470123456"');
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

test('staff without club access cannot download club data', function (string $route) {
    config(['maison.admin_type_grants_all_permissions' => false]);
    $import = DataImport::factory()->create();
    $parameters = ['locale' => 'nl', ...($route === 'admin.clubs.imports.errors' ? ['dataImport' => $import->id] : [])];

    $this->actingAs(User::factory()->admin()->create())
        ->get(route($route, $parameters))
        ->assertForbidden();
})->with([
    'admin.clubs.exports.download',
    'admin.clubs.imports.template',
    'admin.clubs.imports.errors',
]);

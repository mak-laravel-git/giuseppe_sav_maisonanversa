<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ClubImportError;
use App\Enums\ClubImportWarning;
use App\Enums\DataImportFailure;
use App\Enums\DataImportRowAction;
use App\Exports\ClubImportErrorsExport;
use App\Exports\ClubImportSampleExport;
use App\Exports\ClubImportSampleSheet;
use App\Exports\ClubImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreClubImportRequest;
use App\Jobs\Imports\ProcessClubImportJob;
use App\Jobs\Imports\ValidateClubImportJob;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Services\Import\Clubs\ClubSheetColumns;
use App\Services\Import\Clubs\ClubSheetReader;
use App\Services\Import\DataImportManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Upload, preview, confirm and follow a club spreadsheet import.
 */
class ClubImportController extends Controller
{
    private const ROWS_PER_PAGE = 50;

    private const RECENT_IMPORTS = 10;

    /** A running import that is silent for this long probably has no worker. */
    private const SILENT_SECONDS = 60;

    private const FILTERS = ['create', 'update', 'unchanged', 'error', 'failed'];

    public function index(Request $request, string $locale): Response|RedirectResponse
    {
        $active = DataImport::query()->ofType(DataImport::TYPE_CLUBS)->active()->first();

        if ($active !== null) {
            return $this->toImport($locale, $active);
        }

        return Inertia::render('admin/clubs/import', [
            'dataImport' => null,
            'rows' => null,
            'filter' => null,
            ...$this->pageProps(),
        ]);
    }

    public function store(
        StoreClubImportRequest $request,
        string $locale,
        DataImportManager $manager,
    ): RedirectResponse {
        $import = $manager->start(
            $request->user(),
            $request->file('file'),
            DataImport::TYPE_CLUBS,
            function (DataImport $import): void {
                ValidateClubImportJob::dispatch($import->id);
            },
        );

        if ($import === null) {
            throw ValidationException::withMessages(['file' => $this->busyMessage()]);
        }

        return $this->toImport($locale, $import);
    }

    public function show(Request $request, string $locale, DataImport $dataImport): Response
    {
        $this->ensureClubImport($dataImport);

        $filter = $request->string('filter')->toString();
        $filter = in_array($filter, self::FILTERS, true) ? $filter : null;

        return Inertia::render('admin/clubs/import', [
            'dataImport' => fn (): array => $this->summary($dataImport->load('user')),
            'rows' => fn (): LengthAwarePaginator => $this->rows($dataImport, $filter),
            'filter' => $filter,
            ...$this->pageProps(),
        ]);
    }

    public function confirm(string $locale, DataImport $dataImport, DataImportManager $manager): RedirectResponse
    {
        $this->ensureClubImport($dataImport);

        $confirmed = $manager->confirm($dataImport, function (DataImport $import): void {
            ProcessClubImportJob::dispatch($import->id);
        });

        Inertia::flash('toast', $confirmed
            ? ['type' => 'success', 'message' => __('The import has started.')]
            : ['type' => 'warning', 'message' => __('This import can no longer be confirmed.')]);

        return $this->toImport($locale, $dataImport);
    }

    public function cancel(string $locale, DataImport $dataImport, DataImportManager $manager): RedirectResponse
    {
        $this->ensureClubImport($dataImport);

        Inertia::flash('toast', $manager->cancel($dataImport)
            ? ['type' => 'success', 'message' => __('Import cancelled.')]
            : ['type' => 'warning', 'message' => __('This import has already ended.')]);

        return $this->toImport($locale, $dataImport);
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new ClubImportTemplateExport, 'maison-anversa-clubs-template.xlsx');
    }

    public function sample(Request $request): BinaryFileResponse
    {
        return $request->query('format') === 'csv'
            ? Excel::download(new ClubImportSampleSheet, 'maison-anversa-clubs-sample.csv', ExcelType::CSV)
            : Excel::download(new ClubImportSampleExport, 'maison-anversa-clubs-sample.xlsx', ExcelType::XLSX);
    }

    public function errors(string $locale, DataImport $dataImport): BinaryFileResponse
    {
        $this->ensureClubImport($dataImport);

        return Excel::download(
            new ClubImportErrorsExport($dataImport),
            "club-import-{$dataImport->id}-errors.xlsx",
        );
    }

    private function ensureClubImport(DataImport $import): void
    {
        abort_unless($import->type === DataImport::TYPE_CLUBS, 404);
    }

    private function toImport(string $locale, DataImport $import): RedirectResponse
    {
        return redirect()->route('admin.clubs.imports.show', [
            'locale' => $locale,
            'dataImport' => $import->id,
        ]);
    }

    private function busyMessage(): string
    {
        $active = DataImport::query()->ofType(DataImport::TYPE_CLUBS)->active()->with('user')->first();

        return __('Another import is already running (started by :name, :percent% done). Wait for it to finish or cancel it.', [
            'name' => $active?->user?->name ?? __('another administrator'),
            'percent' => $active?->progressPercentage() ?? 0,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function pageProps(): array
    {
        return [
            'columns' => ClubSheetColumns::COLUMNS,
            'requiredColumns' => ClubSheetColumns::REQUIRED,
            'maxRows' => ClubSheetReader::MAX_ROWS,
            'recent' => fn (): array => DataImport::query()
                ->ofType(DataImport::TYPE_CLUBS)
                ->with('user')
                ->latest('id')
                ->limit(self::RECENT_IMPORTS)
                ->get()
                ->map(fn (DataImport $import): array => $this->summary($import))
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(DataImport $import): array
    {
        $meta = (array) $import->meta;
        $failure = DataImportFailure::tryFrom((string) $import->failure_reason);

        return [
            'id' => $import->id,
            'filename' => $import->original_filename,
            'user' => $import->user?->name,
            'status' => $import->status->value,
            'status_label' => $import->status->label(),
            'is_active' => $import->status->isActive(),
            'is_running' => $import->status->isRunning(),
            'waiting_for_worker' => $import->status->isRunning()
                && $import->heartbeat_at?->lt(now()->subSeconds(self::SILENT_SECONDS)) === true,
            'progress' => $import->progressPercentage(),
            'total_rows' => $import->total_rows,
            'actionable_rows' => $import->actionable_rows,
            'processed_rows' => $import->processed_rows,
            'create_rows' => $meta['create_rows'] ?? 0,
            'update_rows' => $meta['update_rows'] ?? 0,
            'live_rows' => $meta['live_rows'] ?? 0,
            'created_count' => $import->created_count,
            'updated_count' => $import->updated_count,
            'unchanged_count' => $import->unchanged_count,
            'error_count' => $import->error_count,
            'failed_count' => $import->failed_count,
            'ignored_columns' => $meta['ignored_columns'] ?? [],
            'failure' => $failure?->message((array) ($meta['failure_parameters'] ?? [])),
            'created_at' => $import->created_at?->toIso8601String(),
        ];
    }

    private function rows(DataImport $import, ?string $filter): LengthAwarePaginator
    {
        return $import->rows()
            ->when($filter === 'failed', fn (Builder $query) => $query->where('result', $filter))
            ->when(
                DataImportRowAction::tryFrom((string) $filter) !== null,
                fn (Builder $query) => $query->where('action', $filter),
            )
            ->orderBy('line_number')
            ->paginate(self::ROWS_PER_PAGE)
            ->withQueryString()
            ->through(fn (DataImportRow $row): array => [
                'id' => $row->id,
                'line' => $row->line_number,
                'name' => (string) ($row->meta['name'] ?? ''),
                'city' => (string) ($row->meta['city'] ?? ''),
                'action' => $row->action->value,
                'action_label' => $row->action->label(),
                'result' => $row->result->value,
                'live' => (bool) ($row->meta['live'] ?? false),
                'changes' => array_map(
                    fn (string $attribute): string => array_search($attribute, ClubSheetColumns::ATTRIBUTES, true) ?: $attribute,
                    (array) ($row->meta['changes'] ?? []),
                ),
                'errors' => ClubImportError::messages((array) $row->errors),
                'warnings' => array_map(
                    fn (string $warning): string => ClubImportWarning::from($warning)->message(),
                    (array) ($row->meta['warnings'] ?? []),
                ),
            ]);
    }
}

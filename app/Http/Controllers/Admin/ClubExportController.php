<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreClubExportRequest;
use App\Jobs\Exports\ExportClubsJob;
use App\Models\DataExport;
use App\Services\Export\DataExportManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ask the queue for a club spreadsheet, and download it once it is made.
 */
class ClubExportController extends Controller
{
    public function store(
        StoreClubExportRequest $request,
        string $locale,
        DataExportManager $manager,
    ): RedirectResponse {
        $export = $manager->start(
            $request->user(),
            DataExport::TYPE_CLUBS,
            $request->validated('format'),
            $locale,
            function (DataExport $export): void {
                ExportClubsJob::dispatch($export->id);
            },
        );

        Inertia::flash('toast', $export !== null
            ? ['type' => 'success', 'message' => __('The export has started. You get a notification when the file is ready.')]
            : ['type' => 'warning', 'message' => __('This file is already being prepared.')]);

        return back();
    }

    public function download(Request $request, string $locale, DataExport $dataExport): StreamedResponse|RedirectResponse
    {
        // Another person's export is not shown to exist.
        abort_unless(
            $dataExport->type === DataExport::TYPE_CLUBS && $dataExport->user_id === $request->user()->id,
            404,
        );

        $disk = Storage::disk('local');

        if (! $dataExport->isDownloadable() || ! $disk->exists($dataExport->file_path)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('This file is no longer available. Start a new export.')]);

            return redirect()->route('admin.clubs.index', ['locale' => $locale]);
        }

        return $disk->download($dataExport->file_path, $dataExport->downloadName());
    }
}

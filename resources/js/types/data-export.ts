export type DataExportFormat = 'xlsx' | 'csv';

export type DataExportSummary = {
    id: number;
    format: DataExportFormat;
    status: 'queued' | 'processing' | 'completed' | 'failed' | 'expired';
    status_label: string;
    is_running: boolean;
    waiting_for_worker: boolean;
    is_downloadable: boolean;
    row_count: number | null;
    expires_at: string | null;
};

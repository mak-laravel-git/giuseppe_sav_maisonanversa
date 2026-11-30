export type DataImportSummary = {
    id: number;
    filename: string;
    user: string | null;
    status:
        | 'validating'
        | 'ready'
        | 'queued'
        | 'processing'
        | 'completed'
        | 'failed'
        | 'cancelled'
        | 'expired';
    status_label: string;
    is_active: boolean;
    is_running: boolean;
    waiting_for_worker: boolean;
    progress: number;
    total_rows: number;
    actionable_rows: number;
    processed_rows: number;
    create_rows: number;
    update_rows: number;
    live_rows: number;
    created_count: number;
    updated_count: number;
    unchanged_count: number;
    error_count: number;
    failed_count: number;
    ignored_columns: string[];
    failure: string | null;
    created_at: string | null;
};

export type DataImportRowFilter =
    | 'create'
    | 'update'
    | 'unchanged'
    | 'error'
    | 'failed';

export type DataImportRowView = {
    id: number;
    line: number;
    name: string;
    city: string;
    action: 'create' | 'update' | 'unchanged' | 'error';
    action_label: string;
    result: 'pending' | 'created' | 'updated' | 'failed' | 'skipped';
    live: boolean;
    changes: string[];
    errors: string[];
    warnings: string[];
};

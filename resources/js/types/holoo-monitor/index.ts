/** قرارداد داده بین HolooMonitorReader (PHP) و صفحه React؛ اطلاعات محرمانه در این قرارداد وجود ندارد. */
export type OperationState = 'queued' | 'running' | 'succeeded' | 'failed';
export type HttpFilter = 'all' | '2xx' | '3xx' | '4xx' | '5xx' | 'no_response';

export interface HolooMonitor {
    name: string;
    enabled: boolean;
    state: 'disabled' | 'unknown' | 'stale' | 'online' | 'error';
    stale: boolean;
    last_check_at: string | null;
    last_success_at: string | null;
    health_error: string | null;
    last_http: { status: number; at: string | null } | null;
    last_request: { status: number | null; at: string | null; duration_ms: number } | null;
    http: { total: number; ok: number; redirects: number; client_errors: number; server_errors: number; no_response: number; avg_ms: number | null };
    inventory: { warehouse: string; last_synced_at: string | null; last_attempt_at: string | null; status: string | null; rows: number; error: string | null };
    webhook: {
        checked_at: string | null;
        fresh: boolean;
        running: boolean | null;
        error: string | null;
        subscription_error: string | null;
        tables: { name: string; subscribed: boolean | null }[];
    };
    operations: Record<'probe' | 'sync', { state: OperationState; updated_at: string } | null>;
    history: { id: number; resource: string; status: string; rows: number; started_at: string | null; finished_at: string | null; error: string | null }[];
    filter: HttpFilter;
    logs: {
        data: { id: number; endpoint: string; method: string; status: number | null; duration_ms: number; at: string | null }[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}

export interface HolooMonitorPageProps {
    monitor: HolooMonitor;
    can_manage: boolean;
}

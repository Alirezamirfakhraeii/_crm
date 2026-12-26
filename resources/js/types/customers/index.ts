/** قرارداد داده‌های مشتریان بین CustomerDirectory و صفحات React؛ اطلاعات ورود هلو در این قرارداد وجود ندارد. */
export type Choice = { id: number; name: string };
export type Options = {
    users: Choice[]; types: Choice[]; sources: Choice[];
    tags: (Choice & { color: string })[];
    lifecycles: { value: string; name: string }[];
};
export type CustomerRow = {
    uuid: string; name: string; code: string; crm_code: string; holoo_name: string | null;
    mobile: string | null; phone: string | null; province: string | null; city: string | null;
    lifecycle: string; active: boolean; blacklisted: boolean | null; type: string | null; owner: string | null;
    balance: string | null; synced_at: string | null;
};
export type CustomerListProps = {
    customers: { data: CustomerRow[]; total: number; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null };
    filters: Record<string, string | number | null>; options: Options; provinces: string[]; cities: string[];
    stats: { all: number; holoo: number; unassigned: number; overdue: number };
    sync: { enabled: boolean; state: { state: string; updated_at: string } | null; last_success: string | null; last_attempt: string | null; status: string | null; message: string | null; rows: number };
    financial: boolean; money_unit: string;
};
export type CustomerProfile = {
    uuid: string; customer_code: string; display_name: string; lifecycle_status: string; entity_type: string;
    is_active: boolean; assigned_user_id: number | null; customer_type_id: number | null; acquisition_source_id: number | null;
    external_code: string | null; external_id: string | null; holoo_name: string | null; holoo_entity_type: string | null;
    mobile: string | null; phone: string | null; fax: string | null; email: string | null; province: string | null; city: string | null;
    district: string | null; address: string | null; postal_code: string | null; job: string | null;
    is_purchaser: boolean | null; is_seller: boolean | null; is_blacklisted: boolean | null; price_type: string | null;
    last_synced_at: string | null; customer_type: string | null; assigned_name: string | null;
    balance: string | null; credit: string | null; floating_cheques: string | null; uncashed_cheques: string | null;
    balance_type?: string | null;
};
export type Followup = {
    id: number; subject: string; due_at: string | null; completed_at: string | null;
    result: string | null; owner: string | null; overdue: boolean;
};
export type CustomerDetailProps = {
    customer: CustomerProfile; options: Options; tag_ids: number[];
    contacts: { id: number; type: string; label: string | null; value: string }[];
    addresses: { id: number; type: string; title: string | null; province: string | null; city: string | null; address: string; postal_code: string | null }[];
    notes: { id: number; content: string; author: string | null; at: string | null }[];
    followups: Followup[]; financial: boolean; money_unit: string;
};

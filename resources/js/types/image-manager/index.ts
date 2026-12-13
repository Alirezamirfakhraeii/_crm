export type ImageUploadItemStatus =
    | 'uploaded'
    | 'processing'
    | 'ready'
    | 'publishing'
    | 'published'
    | 'failed'
    | 'cancelled'
    | 'expired';

export type ImageUploadBatchStatus =
    | 'draft'
    | 'processing'
    | 'ready'
    | 'publishing'
    | 'partially_published'
    | 'completed'
    | 'failed'
    | 'cancelled'
    | 'expired';

export type ProductImageStatus =
    | 'pending'
    | 'published'
    | 'updating'
    | 'deleting'
    | 'deleted'
    | 'missing'
    | 'failed';

export interface ApiResponse<T> {
    data: T;
}

export interface ApiValidationErrors {
    [key: string]: string[];
}

export interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface PaginatedResponse<T> {
    data: T[];

    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };

    meta: PaginationMeta;
}

export interface ImageUploadItem {
    uuid: string;
    code: string | null;

    original_name: string;
    original_mime_type: string;
    original_size: number;
    optimized_size: number | null;

    width: number | null;
    height: number | null;

    status: ImageUploadItemStatus;
    status_label: string;

    compression_percentage: number | null;
    preview_url: string | null;

    can_assign_code: boolean;
    can_retry: boolean;
    can_cancel: boolean;

    attempts: number;
    error_message: string | null;

    processed_at: string | null;
    published_at: string | null;
    created_at: string;
}

export interface ImageUploadBatch {
    uuid: string;

    status: ImageUploadBatchStatus;
    status_label: string;

    total_items: number;

    counts: Record<ImageUploadItemStatus, number>;

    progress: number;
    is_expired: boolean;

    expires_at: string | null;
    completed_at: string | null;
    created_at: string;

    items: ImageUploadItem[];
}

export interface ProductImage {
    uuid: string;

    code: string;
    file_name: string;
    original_name: string | null;

    mime_type: string;

    original_size: number | null;
    optimized_size: number;

    width: number;
    height: number;

    compression_percentage: number | null;

    status: ProductImageStatus;
    status_label: string;

    url: string | null;
    preview_url: string | null;

    can_edit: boolean;
    can_delete: boolean;
    can_restore: boolean;

    uploaded_by?: string | null;
    updated_by?: string | null;

    published_at: string | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
}

export type ImageLibraryStatus =
    | 'all'
    | 'published'
    | 'deleted'
    | 'missing'
    | 'failed';

export type ImageLibrarySort =
    | 'newest'
    | 'oldest'
    | 'code_asc'
    | 'code_desc'
    | 'size_asc'
    | 'size_desc';

export interface ImageLibraryFilters {
    search: string;
    status: ImageLibraryStatus;
    sort: ImageLibrarySort;
    per_page: 12 | 24 | 48 | 96;
    page: number;
}

export interface PublishedImageResult {
    item_uuid: string;
    image_uuid: string;
    code: string;
    file_name: string;
}

export interface FailedImageResult {
    item_uuid: string;
    code: string | null;
    errors: ApiValidationErrors;
}

export interface PublishBatchResult {
    batch_uuid: string;
    status: ImageUploadBatchStatus;

    total: number;
    published_count: number;
    failed_count: number;

    published: PublishedImageResult[];
    failed: FailedImageResult[];
}

export interface ProductImageActivity {
    id: number;

    action: string;
    action_label: string;

    user?: string | null;

    old_values: Record<string, unknown>;
    new_values: Record<string, unknown>;

    created_at: string;
}

export type LocalUploadStatus =
    | 'pending'
    | 'uploading'
    | 'uploaded'
    | 'failed';

export interface LocalUploadFile {
    id: string;
    file: File;
    status: LocalUploadStatus;
    progress: number;
    itemUuid: string | null;
    error: string | null;
}

export type ImageManagerTab =
    | 'upload'
    | 'library'
    | 'trash';

import type {
    ApiResponse,
    ApiValidationErrors,
    ImageLibraryFilters,
    ImageUploadBatch,
    ImageUploadItem,
    PaginatedResponse,
    ProductImage,
    ProductImageActivity,
    PublishBatchResult,
} from '@/types/image-manager';

const BASE_URL = '/image-manager';

export class ImageManagerApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly errors: ApiValidationErrors = {},
    ) {
        super(message);
        this.name = 'ImageManagerApiError';
    }
}

function getCsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((value) => value.startsWith('XSRF-TOKEN='));

    if (!cookie) {
        return '';
    }

    return decodeURIComponent(
        cookie.substring('XSRF-TOKEN='.length),
    );
}

function createHeaders(): Headers {
    const headers = new Headers({
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    });

    const token = getCsrfToken();

    if (token) {
        headers.set('X-XSRF-TOKEN', token);
    } else {
        const meta = document.querySelector<HTMLMetaElement>(
            'meta[name="csrf-token"]',
        );

        if (meta?.content) {
            headers.set('X-CSRF-TOKEN', meta.content);
        }
    }

    return headers;
}

function defaultErrorMessage(status: number): string {
    switch (status) {
        case 401:
            return 'لطفاً مجدداً وارد حساب کاربری شوید.';

        case 403:
            return 'دسترسی به این عملیات مجاز نیست.';

        case 404:
            return 'اطلاعات موردنظر پیدا نشد.';

        case 410:
            return 'مهلت استفاده از این گروه به پایان رسیده است.';

        case 413:
            return 'حجم فایل بیشتر از حد مجاز سرور است.';

        case 419:
            return 'نشست شما منقضی شده است. صفحه را تازه‌سازی کنید.';

        case 422:
            return 'اطلاعات واردشده معتبر نیست.';

        case 429:
            return 'تعداد درخواست‌ها بیش از حد مجاز است. کمی صبر کنید.';

        default:
            return 'خطایی در ارتباط با سرور رخ داد.';
    }
}

function parseApiError(
    status: number,
    body: unknown,
): ImageManagerApiError {
    const payload =
        typeof body === 'object' && body !== null
            ? (body as {
                message?: string;
                errors?: ApiValidationErrors;
            })
            : {};

    const errors = payload.errors ?? {};

    const firstError = Object.values(errors)
        .flat()
        .find((message) => typeof message === 'string');

    return new ImageManagerApiError(
        firstError ||
        (status === 422 ? payload.message : undefined) ||
        defaultErrorMessage(status),
        status,
        errors,
    );
}

async function request<T>(
    path: string,
    options: RequestInit = {},
): Promise<T> {
    const headers = createHeaders();

    new Headers(options.headers).forEach((value, key) => {
        headers.set(key, value);
    });

    if (
        options.body &&
        !(options.body instanceof FormData)
    ) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(`${BASE_URL}${path}`, {
        ...options,
        headers,
        credentials: 'same-origin',
    });

    const body: unknown = await response
        .json()
        .catch(() => null);

    if (!response.ok) {
        throw parseApiError(response.status, body);
    }

    if (body === null) {
        throw new ImageManagerApiError(
            'پاسخ سرور معتبر نیست.',
            response.status,
        );
    }

    return body as T;
}

export const imageManagerApi = {
    async createBatch(): Promise<ImageUploadBatch> {
        const response = await request<
            ApiResponse<ImageUploadBatch>
        >('/batches', {
            method: 'POST',
        });

        return response.data;
    },

    async getBatch(
        uuid: string,
        signal?: AbortSignal,
    ): Promise<ImageUploadBatch> {
        const response = await request<
            ApiResponse<ImageUploadBatch>
        >(`/batches/${encodeURIComponent(uuid)}`, {
            signal,
        });

        return response.data;
    },

    uploadImage(
        batchUuid: string,
        file: File,
        onProgress?: (progress: number) => void,
    ): Promise<ImageUploadItem> {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();

            const formData = new FormData();

            formData.append('image', file);

            xhr.open(
                'POST',
                `${BASE_URL}/batches/${encodeURIComponent(batchUuid)}/items`,
            );

            xhr.responseType = 'json';
            xhr.timeout = 120_000;

            createHeaders().forEach((value, key) => {
                xhr.setRequestHeader(key, value);
            });

            xhr.upload.onprogress = (event) => {
                if (event.lengthComputable) {
                    onProgress?.(
                        Math.round(
                            (event.loaded / event.total) * 100,
                        ),
                    );
                }
            };

            xhr.onload = () => {
                if (
                    xhr.status >= 200 &&
                    xhr.status < 300 &&
                    xhr.response?.data
                ) {
                    resolve(xhr.response.data as ImageUploadItem);

                    return;
                }

                reject(
                    parseApiError(xhr.status, xhr.response),
                );
            };

            xhr.onerror = () => {
                reject(
                    new ImageManagerApiError(
                        'ارتباط با سرور قطع شد.',
                        0,
                    ),
                );
            };

            xhr.ontimeout = () => {
                reject(
                    new ImageManagerApiError(
                        'زمان ارسال تصویر به پایان رسید.',
                        408,
                    ),
                );
            };

            xhr.onabort = () => {
                reject(
                    new ImageManagerApiError(
                        'ارسال تصویر لغو شد.',
                        0,
                    ),
                );
            };

            xhr.send(formData);
        });
    },

    async assignCode(
        uuid: string,
        code: string,
    ): Promise<ImageUploadItem> {
        const response = await request<
            ApiResponse<ImageUploadItem>
        >(`/items/${encodeURIComponent(uuid)}/code`, {
            method: 'PATCH',
            body: JSON.stringify({ code }),
        });

        return response.data;
    },

    async publishBatch(
        uuid: string,
    ): Promise<PublishBatchResult> {
        const response = await request<
            ApiResponse<PublishBatchResult>
        >(`/batches/${encodeURIComponent(uuid)}/publish`, {
            method: 'POST',
        });

        return response.data;
    },

    listImages(
        filters: ImageLibraryFilters,
        signal?: AbortSignal,
    ): Promise<PaginatedResponse<ProductImage>> {
        const query = new URLSearchParams({
            search: filters.search,
            status: filters.status,
            sort: filters.sort,
            per_page: String(filters.per_page),
            page: String(filters.page),
        });

        return request<PaginatedResponse<ProductImage>>(
            `/library?${query.toString()}`,
            { signal },
        );
    },

    async getImage(
        uuid: string,
    ): Promise<ProductImage> {
        const response = await request<
            ApiResponse<ProductImage>
        >(`/library/${encodeURIComponent(uuid)}`);

        return response.data;
    },

    async renameImage(
        uuid: string,
        code: string,
    ): Promise<ProductImage> {
        const response = await request<
            ApiResponse<ProductImage>
        >(`/library/${encodeURIComponent(uuid)}/code`, {
            method: 'PATCH',
            body: JSON.stringify({ code }),
        });

        return response.data;
    },

    async replaceImage(
        uuid: string,
        file: File,
    ): Promise<ProductImage> {
        const formData = new FormData();

        formData.append('image', file);

        const response = await request<
            ApiResponse<ProductImage>
        >(`/library/${encodeURIComponent(uuid)}/replace`, {
            method: 'POST',
            body: formData,
        });

        return response.data;
    },

    async deleteImage(
        uuid: string,
    ): Promise<ProductImage> {
        const response = await request<
            ApiResponse<ProductImage>
        >(`/library/${encodeURIComponent(uuid)}`, {
            method: 'DELETE',
        });

        return response.data;
    },

    async restoreImage(
        uuid: string,
    ): Promise<ProductImage> {
        const response = await request<
            ApiResponse<ProductImage>
        >(`/library/${encodeURIComponent(uuid)}/restore`, {
            method: 'POST',
        });

        return response.data;
    },

    getActivities(
        uuid: string,
        page = 1,
    ): Promise<PaginatedResponse<ProductImageActivity>> {
        return request<
            PaginatedResponse<ProductImageActivity>
        >(
            `/library/${encodeURIComponent(uuid)}/activities?page=${page}`,
        );
    },
};

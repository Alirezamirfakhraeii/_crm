import { useEffect, useState } from 'react';
import { imageManagerApi } from '@/lib/image-manager/api';
import { getErrorMessage } from '@/lib/image-manager/utils';
import type { ImageLibraryFilters, PaginatedResponse, ProductImage } from '@/types/image-manager';

export function useImageLibrary(status: 'published' | 'deleted') {
    const [filters, setFilters] = useState<ImageLibraryFilters>({ search: '', status, sort: 'newest', per_page: 24, page: 1 });
    const [result, setResult] = useState<PaginatedResponse<ProductImage> | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [revision, setRevision] = useState(0);
    useEffect(() => {
        const controller = new AbortController();
        let active = true;
        const timer = setTimeout(() => {
            setLoading(true);
            setError('');
            void imageManagerApi.listImages(filters, controller.signal).then((data) => {
                if (!active) return;
                if (filters.page > data.meta.last_page) {
                    setFilters((previous) => ({ ...previous, page: Math.max(1, data.meta.last_page) }));
                } else setResult(data);
            }).catch((err: unknown) => { if (active) setError(getErrorMessage(err)); }).finally(() => { if (active) setLoading(false); });
        }, 250);
        return () => { active = false; clearTimeout(timer); controller.abort(); };
    }, [filters, revision]);
    function updateFilters(changes: Partial<ImageLibraryFilters>) {
        setLoading(true);
        setFilters((previous) => ({ ...previous, page: 1, ...changes }));
    }
    function refresh() { setLoading(true); setRevision((value) => value + 1); }
    return { filters, result, loading, error, updateFilters, refresh };
}

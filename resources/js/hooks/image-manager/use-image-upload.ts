import {useEffect, useRef, useState} from 'react';
import {toast} from 'sonner';
import {imageManagerApi} from '@/lib/image-manager/api';
import {getErrorMessage, normalizeImageCode, validateImageCode, validateImageFile} from '@/lib/image-manager/utils';
import type {ImageUploadBatch, LocalUploadFile} from '@/types/image-manager';

const KEY = 'asa-image-upload-batch';

function remember(uuid: string | null) {
    try {
        if (uuid) sessionStorage.setItem(KEY, uuid); else sessionStorage.removeItem(KEY);
    } catch { /* storage unavailable */
    }
}

async function changeItem(uuid: string, operation: 'retry' | 'cancel') {
    const cookie = document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='));
    const headers: Record<string, string> = {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'};
    if (cookie) headers['X-XSRF-TOKEN'] = decodeURIComponent(cookie.slice(11));
    else {
        const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
        if (token) headers['X-CSRF-TOKEN'] = token;
    }
    const response = await fetch(`/image-manager/items/${encodeURIComponent(uuid)}/${operation}`, {
        method: 'POST',
        headers,
        credentials: 'same-origin'
    });
    const body = await response.json().catch(() => null);
    if (!response.ok) throw new Error(body?.message ?? 'عملیات ناموفق بود.');
}

export function useImageUpload(limits: { max_files: number; max_file_size: number }) {
    const [batch, setBatch] = useState<ImageUploadBatch | null>(null);
    const [files, setFiles] = useState<LocalUploadFile[]>([]);
    const [drafts, setDrafts] = useState<Record<string, string>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [uploading, setUploading] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const [recovering, setRecovering] = useState(true);
    const [connectionError, setConnectionError] = useState('');
    const lock = useRef(false);
    const uuid = batch?.uuid;
    const processing = batch?.items.some(i => ['uploaded', 'processing', 'publishing'].includes(i.status)) ?? false;
    useEffect(() => {
        let active = true;

        async function restore() {
            try {
                const id = sessionStorage.getItem(KEY);
                if (id) {
                    const result = await imageManagerApi.getBatch(id);
                    if (active) setBatch(result);
                }
            } catch (e) {
                if (active) setConnectionError(getErrorMessage(e));
            } finally {
                if (active) setRecovering(false);
            }
        }

        void restore();
        return () => {
            active = false;
        };
    }, []);

    async function refreshBatch() {
        const id = uuid ?? sessionStorage.getItem(KEY);
        if (!id) return;
        try {
            setBatch(await imageManagerApi.getBatch(id));
            setConnectionError('');
        } catch (e) {
            setConnectionError(getErrorMessage(e));
            throw e;
        }
    }

    useEffect(() => {
        if (!uuid || busy || !processing) return;
        let active = true;
        let timer: ReturnType<typeof setTimeout>;
        const controller = new AbortController();

        async function poll() {
            try {
                const result = await imageManagerApi.getBatch(uuid!, controller.signal);
                if (active && !lock.current) {
                    setBatch(result);
                    setConnectionError('');
                }
            } catch (e) {
                if (active) setConnectionError(getErrorMessage(e));
            } finally {
                if (active) timer = setTimeout(poll, 3000);
            }
        }

        timer = setTimeout(poll, 3000);
        return () => {
            active = false;
            clearTimeout(timer);
            controller.abort();
        };
    }, [uuid, busy, processing]);

    async function run(task: () => Promise<void>) {
        if (lock.current || recovering) return;
        lock.current = true;
        setBusy(true);
        try {
            await task();
        } catch (e) {
            toast.error(getErrorMessage(e));
        } finally {
            lock.current = false;
            setBusy(false);
        }
    }

    function updateFile(id: string, changes: Partial<LocalUploadFile>) {
        setFiles(old => old.map(f => f.id === id ? {...f, ...changes} : f));
    }

    async function uploadFiles(selected: File[]) {
        await run(async () => {
            if (connectionError) throw new Error('ابتدا وضعیت گروه را تازه‌سازی کنید.');
            const valid = selected.filter(f => {
                const error = validateImageFile(f) || (f.size > limits.max_file_size ? 'حجم فایل بیش از حد مجاز است.' : null);
                if (error) toast.error(`${f.name}: ${error}`);
                return !error;
            });
            if (!valid.length) return;
            if ((batch?.total_items ?? 0) + valid.length > limits.max_files) throw new Error('ظرفیت گروه کافی نیست.');
            setUploading(true);
            try {
                const current = batch ?? await imageManagerApi.createBatch();
                remember(current.uuid);
                setBatch(current);
                const queue: LocalUploadFile[] = valid.map(file => ({
                    id: crypto.randomUUID(),
                    file,
                    status: 'pending',
                    progress: 0,
                    itemUuid: null,
                    error: null
                }));
                setFiles(old => [...old, ...queue]);
                let cursor = 0;

                async function worker() {
                    while (cursor < queue.length) {
                        const f = queue[cursor++];
                        updateFile(f.id, {status: 'uploading'});
                        try {
                            const item = await imageManagerApi.uploadImage(current.uuid, f.file, progress => updateFile(f.id, {progress}));
                            updateFile(f.id, {status: 'uploaded', progress: 100, itemUuid: item.uuid});
                        } catch (e) {
                            updateFile(f.id, {status: 'failed', error: getErrorMessage(e)});
                        }
                    }
                }

                await Promise.all(Array.from({length: Math.min(3, queue.length)}, () => worker()));
                try {
                    setBatch(await imageManagerApi.getBatch(current.uuid));
                    setConnectionError('');
                } catch (e) {
                    setConnectionError(getErrorMessage(e));
                }
            } finally {
                setUploading(false);
            }
        });
    }

    function setDraft(id: string, value: string) {
        setDrafts(old => ({...old, [id]: value}));
    }

    async function assignCode(id: string, raw: string) {
        await run(async () => {
            const code = normalizeImageCode(raw);
            const error = validateImageCode(code);
            if (error) {
                setErrors(old => ({...old, [id]: error}));
                return;
            }
            try {
                const item = await imageManagerApi.assignCode(id, code);
                setBatch(old => old ? {...old, items: old.items.map(i => i.uuid === id ? item : i)} : old);
                setDraft(id, code);
                setErrors(old => ({...old, [id]: ''}));
            } catch (e) {
                setErrors(old => ({...old, [id]: getErrorMessage(e)}));
            }
        });
    }

    const readyItems = batch?.items.filter(i => i.status === 'ready') ?? [];
    const canPublish = !!batch && !batch.is_expired && !busy && !processing && !recovering && !connectionError && readyItems.length > 0 && readyItems.every(i => !!i.code && normalizeImageCode(drafts[i.uuid] ?? i.code) === i.code);

    async function publishBatch() {
        if (!canPublish || !uuid) return;
        await run(async () => {
            setPublishing(true);
            try {
                const result = await imageManagerApi.publishBatch(uuid);
                toast.success(`${result.published_count} تصویر منتشر شد.`);
                setErrors(old => ({...old, ...Object.fromEntries(result.failed.map(i => [i.item_uuid, Object.values(i.errors).flat().join(' ')]))}));
                if (result.failed_count) toast.error(`${result.failed_count} تصویر منتشر نشد.`);
            } finally {
                setPublishing(false);
                await refreshBatch();
            }
        });
    }

    async function itemOperation(id: string, operation: 'retry' | 'cancel') {
        await run(async () => {
            try {
                await changeItem(id, operation);
            } finally {
                await refreshBatch();
            }
        });
    }

    function resetBatch() {
        if (lock.current || processing || recovering) return;
        remember(null);
        setBatch(null);
        setFiles([]);
        setDrafts({});
        setErrors({});
        setConnectionError('');
    }

    return {
        batch,
        files,
        drafts,
        errors,
        busy,
        uploading,
        publishing,
        processing,
        recovering,
        connectionError,
        readyItems,
        canPublish,
        setDraft,
        assignCode,
        uploadFiles,
        publishBatch,
        itemOperation,
        resetBatch,
        refreshBatch
    };
}

import { CloudUpload, FileImage } from 'lucide-react';
import { useRef, useState } from 'react';
import type { DragEvent } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { formatFileSize } from '@/lib/image-manager/utils';

interface ImageDropzoneProps {
    onFilesSelected: (files: File[]) => void;
    disabled?: boolean;
    maxFiles?: number;
    maxFileSize?: number;
}

export function ImageDropzone({
                                  onFilesSelected,
                                  disabled = false,
                                  maxFiles = 50,
                                  maxFileSize = 20 * 1024 * 1024,
                              }: ImageDropzoneProps) {
    const inputRef = useRef<HTMLInputElement>(null);

    const dragCounter = useRef(0);

    const [dragging, setDragging] = useState(false);

    function handleDragEnter(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();

        if (disabled) return;

        dragCounter.current += 1;

        setDragging(true);
    }

    function handleDragLeave(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();

        dragCounter.current = Math.max(
            0,
            dragCounter.current - 1,
        );

        if (dragCounter.current === 0) {
            setDragging(false);
        }
    }

    function handleDrop(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();

        dragCounter.current = 0;

        setDragging(false);

        if (disabled) return;

        onFilesSelected(
            Array.from(event.dataTransfer.files),
        );
    }

    return (
        <div
            onDragEnter={handleDragEnter}
            onDragLeave={handleDragLeave}
            onDragOver={(event) => event.preventDefault()}
            onDrop={handleDrop}
            className={cn(
                'relative flex flex-col items-center justify-center',
                'rounded-2xl border-2 border-dashed p-8 text-center',
                'transition-all duration-200 sm:p-12',
                dragging
                    ? 'border-[#00518C] bg-[#00518C]/10'
                    : 'border-border bg-card hover:border-[#00518C]/50',
                disabled && 'opacity-60',
            )}
        >
            <input
                ref={inputRef}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                multiple
                disabled={disabled}
                className="hidden"
                onChange={(event) => {
                    const files = Array.from(
                        event.target.files ?? [],
                    );

                    onFilesSelected(files);

                    event.target.value = '';
                }}
            />

            <div className="mb-5 flex size-20 items-center justify-center rounded-3xl bg-[#00518C]/10">
                <CloudUpload className="size-10 text-[#00518C] dark:text-sky-400" />
            </div>

            <h2 className="text-lg font-bold">
                {dragging
                    ? 'تصاویر را رها کنید'
                    : 'تصاویر محصولات را آپلود کنید'}
            </h2>

            <p className="mt-2 text-sm text-muted-foreground">
                فایل‌های خود را به این قسمت بکشید و رها کنید
            </p>

            <Button
                type="button"
                disabled={disabled}
                onClick={() => inputRef.current?.click()}
                className="mt-6 gap-2 bg-[#00518C] text-white hover:bg-[#003D6B]"
            >
                <FileImage className="size-4" />

                انتخاب تصاویر
            </Button>

            <div className="mt-6 flex flex-wrap justify-center gap-x-4 gap-y-2 text-xs text-muted-foreground">
                <span>JPG / PNG / WEBP</span>

                <span>حداکثر {maxFiles} تصویر</span>

                <span>
                    حداکثر {formatFileSize(maxFileSize)} هر فایل
                </span>
            </div>
        </div>
    );
}

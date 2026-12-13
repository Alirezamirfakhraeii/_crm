import { useId, useRef, useState } from 'react';
import { CheckCircle2, FileSpreadsheet, UploadCloud, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type ExcelFileInputProps = {
    title: string;
    description: string;
    file: File | null;
    onChange: (file: File | null) => void;
    disabled?: boolean;
    error?: string;
};

const MAX_FILE_SIZE = 50 * 1024 * 1024;

export function ExcelFileInput({
                                   title,
                                   description,
                                   file,
                                   onChange,
                                   disabled = false,
                                   error,
                               }: ExcelFileInputProps) {
    const id = useId();
    const inputRef = useRef<HTMLInputElement>(null);

    const [dragging, setDragging] = useState(false);
    const [localError, setLocalError] = useState('');

    function selectFile(selectedFile?: File) {
        if (!selectedFile || disabled) {
            return;
        }

        setLocalError('');

        if (!/\.(xlsx|xls)$/i.test(selectedFile.name)) {
            setLocalError('فرمت فایل باید XLSX یا XLS باشد.');
            return;
        }

        if (selectedFile.size > MAX_FILE_SIZE) {
            setLocalError('حجم فایل نباید بیشتر از ۵۰ مگابایت باشد.');
            return;
        }

        onChange(selectedFile);
    }

    function removeFile() {
        onChange(null);
        setLocalError('');

        if (inputRef.current) {
            inputRef.current.value = '';
        }
    }

    const message = localError || error;

    return (
        <div className="space-y-3">
            <div className="space-y-1">
                <Label htmlFor={id} className="font-semibold">
                    {title}
                </Label>

                <p className="text-xs leading-6 text-muted-foreground">
                    {description}
                </p>
            </div>

            <div
                className={cn(
                    'relative rounded-xl border-2 border-dashed p-5 transition-colors',
                    'bg-muted/20',
                    dragging && 'border-primary bg-primary/5',
                    file && 'border-emerald-500/50 bg-emerald-500/5',
                    message && 'border-destructive',
                    disabled && 'opacity-60',
                )}
                onDragOver={(event) => {
                    event.preventDefault();

                    if (!disabled) {
                        setDragging(true);
                    }
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={(event) => {
                    event.preventDefault();
                    setDragging(false);

                    selectFile(event.dataTransfer.files[0]);
                }}
            >
                <input
                    id={id}
                    ref={inputRef}
                    type="file"
                    accept=".xlsx,.xls"
                    disabled={disabled}
                    className="sr-only"
                    onChange={(event) => {
                        selectFile(event.target.files?.[0]);
                        event.target.value = '';
                    }}
                />

                {file ? (
                    <div className="flex items-center gap-3">
                        <div className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600">
                            <FileSpreadsheet className="size-6" />
                        </div>

                        <div className="min-w-0 flex-1">
                            <p
                                dir="ltr"
                                className="truncate text-sm font-medium"
                                title={file.name}
                            >
                                {file.name}
                            </p>

                            <p className="mt-1 text-xs text-muted-foreground">
                                {(file.size / 1024 / 1024).toFixed(2)} MB
                            </p>
                        </div>

                        <CheckCircle2 className="size-5 shrink-0 text-emerald-600" />

                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            disabled={disabled}
                            onClick={removeFile}
                            aria-label="حذف فایل"
                        >
                            <X className="size-4" />
                        </Button>
                    </div>
                ) : (
                    <div className="flex flex-col items-center gap-3 py-3 text-center">
                        <div className="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <UploadCloud className="size-6" />
                        </div>

                        <div>
                            <p className="text-sm font-medium">
                                فایل اکسل را اینجا رها کنید
                            </p>

                            <p className="mt-1 text-xs text-muted-foreground">
                                XLSX / XLS — حداکثر ۵۰ مگابایت
                            </p>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={disabled}
                            onClick={() => inputRef.current?.click()}
                        >
                            انتخاب فایل
                        </Button>
                    </div>
                )}
            </div>

            {message && (
                <p role="alert" className="text-xs text-destructive">
                    {message}
                </p>
            )}
        </div>
    );
}

import {Head} from '@inertiajs/react';
import {CloudUpload, Images, Trash2} from 'lucide-react';
import {useState} from 'react';
import {ImageManagerHeader} from '@/components/image-manager/image-manager-header';
import {UploadPanel} from '@/components/image-manager/upload-panel';
import {ImageLibrary} from '@/components/image-manager/image-library';
import {useImageUpload} from '@/hooks/image-manager/use-image-upload';
import {cn} from '@/lib/utils';
import type {ImageManagerTab} from '@/types/image-manager';

interface ImageManagerPageProps {
    limits: { max_files: number; max_file_size: number; webp_quality: number };
}

const tabs = [{id: 'upload', label: 'آپلود تصاویر', icon: CloudUpload}, {
    id: 'library',
    label: 'کتابخانه تصاویر',
    icon: Images
}, {id: 'trash', label: 'سطل زباله', icon: Trash2}] as const;
export default function ImageManagerPage({limits}: ImageManagerPageProps) {
    const [activeTab, setActiveTab] = useState<ImageManagerTab>('upload');
    const upload = useImageUpload(limits);
    return <><Head title="مدیریت تصاویر"/>
        <div dir="rtl" className="mx-auto flex w-full max-w-[1600px] flex-col gap-6 p-4 md:p-6"><ImageManagerHeader/>
            <div className="flex gap-1 overflow-x-auto rounded-xl border bg-card p-1.5">{tabs.map(tab => {
                const Icon = tab.icon;
                return <button key={tab.id} type="button" aria-pressed={activeTab === tab.id}
                               onClick={() => setActiveTab(tab.id)}
                               className={cn('flex shrink-0 items-center justify-center gap-2 rounded-lg px-4 py-3 text-sm font-medium transition-colors sm:flex-1', activeTab === tab.id ? 'bg-[#00518C] text-white shadow-sm' : 'text-muted-foreground hover:bg-muted')}>
                    <Icon className="size-4"/>{tab.label}{tab.id === 'upload' && upload.processing &&
                    <span className="size-2 animate-pulse rounded-full bg-amber-400"/>}</button>;
            })}</div>
            <div hidden={activeTab !== 'upload'}><UploadPanel limits={limits} upload={upload}/></div>
            {activeTab === 'library' && <ImageLibrary key="published" status="published"/>}{activeTab === 'trash' &&
                <ImageLibrary key="deleted" status="deleted"/>}</div>
    </>;
}

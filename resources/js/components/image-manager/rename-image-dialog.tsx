import { ImageOperationDialog } from './image-operation-dialog';
import type { OperationProps } from './image-operation-dialog';
export function RenameImageDialog(props: OperationProps) { return <ImageOperationDialog {...props} operation="rename"/>; }

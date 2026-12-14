import { ImageOperationDialog } from './image-operation-dialog';
import type { OperationProps } from './image-operation-dialog';
export function RestoreImageDialog(props: OperationProps) { return <ImageOperationDialog {...props} operation="restore"/>; }

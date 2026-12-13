import { ImageOperationDialog } from './image-operation-dialog';
import type { OperationProps } from './image-operation-dialog';
export function ReplaceImageDialog(props: OperationProps) { return <ImageOperationDialog {...props} operation="replace"/>; }

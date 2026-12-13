import { ImageOperationDialog } from './image-operation-dialog';
import type { OperationProps } from './image-operation-dialog';
export function DeleteImageDialog(props: OperationProps) { return <ImageOperationDialog {...props} operation="delete"/>; }

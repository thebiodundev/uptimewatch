import { AlertTriangle } from 'lucide-react'
import { Button } from './Button'
import { Modal } from './Modal'
import { Spinner } from './Spinner'

interface ConfirmDialogProps {
  isOpen: boolean
  onClose: () => void
  onConfirm: () => void
  title: string
  description: string
  consequence?: string
  confirmLabel?: string
  cancelLabel?: string
  isConfirming?: boolean
  destructive?: boolean
}

export function ConfirmDialog({
  isOpen,
  onClose,
  onConfirm,
  title,
  description,
  consequence,
  confirmLabel = 'Confirm',
  cancelLabel = 'Cancel',
  isConfirming = false,
  destructive = false,
}: ConfirmDialogProps) {
  return (
    <Modal
      isOpen={isOpen}
      onClose={isConfirming ? () => undefined : onClose}
      title={title}
      maxWidthClassName="max-w-md"
    >
      <div className="space-y-4">
        <div className="flex items-start gap-3">
          {destructive && (
            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-status-error-border bg-status-error-bg text-status-error">
              <AlertTriangle className="h-5 w-5" aria-hidden="true" />
            </div>
          )}
          <div className="space-y-1.5 text-sm">
            <p className="text-text-primary">{description}</p>
            {consequence && (
              <p className="text-xs leading-relaxed text-text-secondary">{consequence}</p>
            )}
          </div>
        </div>

        <div className="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
          <Button variant="secondary" size="sm" onClick={onClose} disabled={isConfirming}>
            {cancelLabel}
          </Button>
          <button
            type="button"
            onClick={onConfirm}
            disabled={isConfirming}
            className={
              destructive
                ? 'inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-status-error-border bg-status-error px-3.5 text-sm font-medium text-white shadow-surface-sm transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60'
                : 'inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-accent px-3.5 text-sm font-medium text-accent-contrast shadow-surface-sm transition-colors hover:bg-accent-hover disabled:cursor-not-allowed disabled:opacity-60'
            }
          >
            {isConfirming && <Spinner className="h-3.5 w-3.5" />}
            <span>{confirmLabel}</span>
          </button>
        </div>
      </div>
    </Modal>
  )
}

import { AlertTriangle, Check, Copy, KeyRound, ShieldAlert, X } from 'lucide-react'
import { useState } from 'react'
import type { HeartbeatSetupSecret } from '../../types'
import { buildHeartbeatSnippets, cn, type HeartbeatSnippetLanguage } from '../../utils'
import { Button } from '../ui'

interface HeartbeatTokenModalProps {
  isOpen: boolean
  monitorName: string
  setup: HeartbeatSetupSecret | null
  reason: 'created' | 'regenerated'
  onClose: () => void
}

export function HeartbeatTokenModal({
  isOpen,
  monitorName,
  setup,
  reason,
  onClose,
}: HeartbeatTokenModalProps) {
  const [activeLang, setActiveLang] = useState<HeartbeatSnippetLanguage>('shell')
  const [copiedKey, setCopiedKey] = useState<string | null>(null)

  if (!isOpen || !setup) {
    return null
  }

  const snippets = buildHeartbeatSnippets(setup.endpoint_url, monitorName)
  const activeSnippet = snippets.find((tab) => tab.id === activeLang) ?? snippets[0]

  async function handleCopy(key: string, value: string) {
    try {
      await navigator.clipboard.writeText(value)
      setCopiedKey(key)
      window.setTimeout(() => {
        setCopiedKey((current) => (current === key ? null : current))
      }, 2200)
    } catch {
      // Fallback ignored if clipboard permissions are blocked
    }
  }

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="heartbeat-token-modal-title"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-[2px]"
    >
      <div className="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl border border-border bg-surface p-6 shadow-2xl">
        <div className="flex items-start justify-between gap-3">
          <div className="flex items-start gap-3">
            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-accent-border bg-accent-soft text-accent">
              <KeyRound className="h-5 w-5" aria-hidden="true" />
            </div>
            <div>
              <h2
                id="heartbeat-token-modal-title"
                className="text-lg font-semibold text-text-primary"
              >
                {reason === 'created'
                  ? `Heartbeat Ready: ${monitorName}`
                  : `New Secret Generated: ${monitorName}`}
              </h2>
              <p className="mt-0.5 text-xs text-text-secondary">
                {reason === 'created'
                  ? 'Copy your unique heartbeat endpoint and add it to your scheduled job or script.'
                  : 'Your previous heartbeat token has been revoked. Update your external clients immediately.'}
              </p>
            </div>
          </div>

          <button
            type="button"
            onClick={onClose}
            aria-label="Close secret setup modal"
            className="cursor-pointer rounded-lg p-1 text-text-muted hover:bg-surface-hover hover:text-text-primary"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>

        {/* One-time security warning */}
        <div
          role="alert"
          className="mt-4 flex items-start gap-2.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-800 dark:text-amber-300"
        >
          <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
          <div className="space-y-0.5">
            <p className="font-semibold">This secret token will only be shown once.</p>
            <p className="opacity-90">
              UptimeWatch stores only a cryptographic SHA-256 hash. After closing this
              window, you cannot view this token again—you would need to regenerate a new
              token. Store it in environment variables, never in Git.
            </p>
          </div>
        </div>

        {/* Endpoint & Token fields */}
        <div className="mt-5 space-y-3">
          <div>
            <div className="flex items-center justify-between gap-2">
              <label className="text-xs font-semibold text-text-primary">
                Heartbeat Endpoint (POST)
              </label>
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={() => void handleCopy('endpoint', setup.endpoint_url)}
              >
                {copiedKey === 'endpoint' ? (
                  <>
                    <Check className="h-3.5 w-3.5 text-status-ok" aria-hidden="true" />
                    <span>Copied URL</span>
                  </>
                ) : (
                  <>
                    <Copy className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Copy Endpoint</span>
                  </>
                )}
              </Button>
            </div>
            <div className="mt-1.5 overflow-x-auto rounded-xl border border-border bg-bg-subtle px-3.5 py-2.5 font-mono text-xs text-text-primary select-all">
              {setup.endpoint_url}
            </div>
          </div>

          <div>
            <div className="flex items-center justify-between gap-2">
              <label className="text-xs font-semibold text-text-primary">
                Raw Secret Token
              </label>
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => void handleCopy('token', setup.token)}
              >
                {copiedKey === 'token' ? (
                  <>
                    <Check className="h-3.5 w-3.5 text-status-ok" aria-hidden="true" />
                    <span>Copied Token</span>
                  </>
                ) : (
                  <>
                    <Copy className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Copy Token</span>
                  </>
                )}
              </Button>
            </div>
            <div className="mt-1.5 overflow-x-auto rounded-xl border border-border bg-bg-subtle px-3.5 py-2 font-mono text-xs text-text-secondary select-all">
              {setup.token}
            </div>
          </div>
        </div>

        {/* Copy-ready integration snippets */}
        <div className="mt-6 space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h3 className="text-sm font-semibold text-text-primary">
              Integration Examples
            </h3>
            <div
              role="tablist"
              aria-label="Integration snippet languages"
              className="inline-flex flex-wrap gap-1 rounded-xl border border-border bg-bg-subtle p-1"
            >
              {snippets.map((tab) => {
                const isActive = tab.id === activeSnippet.id
                return (
                  <button
                    key={tab.id}
                    type="button"
                    role="tab"
                    aria-selected={isActive}
                    onClick={() => setActiveLang(tab.id)}
                    className={cn(
                      'cursor-pointer rounded-lg px-2.5 py-1 text-xs font-medium transition-colors',
                      isActive
                        ? 'bg-surface text-text-primary shadow-surface-sm'
                        : 'text-text-secondary hover:text-text-primary',
                    )}
                  >
                    {tab.label}
                  </button>
                )
              })}
            </div>
          </div>

          <div className="overflow-hidden rounded-xl border border-border bg-bg-subtle">
            <div className="flex items-center justify-between gap-2 border-b border-border px-3.5 py-2">
              <span className="text-xs font-medium text-text-secondary">
                {activeSnippet.label} Example
              </span>
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={() =>
                  void handleCopy(`snippet-${activeSnippet.id}`, activeSnippet.code)
                }
              >
                {copiedKey === `snippet-${activeSnippet.id}` ? (
                  <>
                    <Check className="h-3.5 w-3.5 text-status-ok" aria-hidden="true" />
                    <span>Copied Snippet</span>
                  </>
                ) : (
                  <>
                    <Copy className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Copy Example</span>
                  </>
                )}
              </Button>
            </div>
            <pre className="max-h-64 overflow-auto p-3.5 font-mono text-xs leading-relaxed text-text-primary">
              <code>{activeSnippet.code}</code>
            </pre>
            <div className="flex items-start gap-2 border-t border-border bg-surface/60 px-3.5 py-2 text-[11px] text-text-muted">
              <AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
              <span>{activeSnippet.notes}</span>
            </div>
          </div>
        </div>

        <div className="mt-6 flex items-center justify-end border-t border-border pt-4">
          <Button type="button" variant="primary" size="sm" onClick={onClose}>
            I Have Saved This Token
          </Button>
        </div>
      </div>
    </div>
  )
}

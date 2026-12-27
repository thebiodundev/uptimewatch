import { AlertCircle } from 'lucide-react'
import { useEffect, useState, type FormEvent } from 'react'
import type { AdminStatusPage, StatusPagePayload, ValidationErrors } from '../../types'
import { cn, extractValidationErrors, formatApiError } from '../../utils'
import { Button, Modal, Spinner } from '../ui'

interface StatusPageFormModalProps {
  isOpen: boolean
  mode: 'create' | 'edit'
  initialPage?: AdminStatusPage | null
  onClose: () => void
  onSubmit: (payload: StatusPagePayload) => Promise<void>
  isSubmitting: boolean
}

function slugify(value: string): string {
  return value
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 100)
}

export function StatusPageFormModal({
  isOpen,
  mode,
  initialPage,
  onClose,
  onSubmit,
  isSubmitting,
}: StatusPageFormModalProps) {
  const [name, setName] = useState('')
  const [slug, setSlug] = useState('')
  const [slugManuallyEdited, setSlugManuallyEdited] = useState(false)
  const [organizationName, setOrganizationName] = useState('')
  const [description, setDescription] = useState('')
  const [primaryColor, setPrimaryColor] = useState('#10B981')
  const [accentColor, setAccentColor] = useState('#059669')
  const [seoTitle, setSeoTitle] = useState('')
  const [seoDescription, setSeoDescription] = useState('')
  const [isPublic, setIsPublic] = useState(true)
  const [isPublished, setIsPublished] = useState(false)
  const [fieldErrors, setFieldErrors] = useState<ValidationErrors>({})
  const [formError, setFormError] = useState<string | null>(null)

  useEffect(() => {
    if (!isOpen) {
      return
    }

    if (mode === 'edit' && initialPage) {
      setName(initialPage.name)
      setSlug(initialPage.slug)
      setSlugManuallyEdited(true)
      setOrganizationName(initialPage.organization_name ?? '')
      setDescription(initialPage.description ?? '')
      setPrimaryColor(initialPage.brand_primary_color || '#10B981')
      setAccentColor(initialPage.brand_accent_color || '#059669')
      setSeoTitle(initialPage.seo_title ?? '')
      setSeoDescription(initialPage.seo_description ?? '')
      setIsPublic(initialPage.is_public)
      setIsPublished(initialPage.is_published)
    } else {
      setName('')
      setSlug('')
      setSlugManuallyEdited(false)
      setOrganizationName('')
      setDescription('')
      setPrimaryColor('#10B981')
      setAccentColor('#059669')
      setSeoTitle('')
      setSeoDescription('')
      setIsPublic(true)
      setIsPublished(false)
    }

    setFieldErrors({})
    setFormError(null)
  }, [isOpen, mode, initialPage])

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (isSubmitting) {
      return
    }

    setFormError(null)
    const errors: ValidationErrors = {}
    const trimmedName = name.trim()
    const trimmedSlug = slug.trim().toLowerCase()

    if (!trimmedName) {
      errors.name = ['Status page name is required.']
    }
    if (!trimmedSlug || !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(trimmedSlug)) {
      errors.slug = ['Slug must use lowercase letters, numbers, and hyphens only.']
    }
    if (!/^#[0-9A-Fa-f]{6}$/.test(primaryColor)) {
      errors.brand_primary_color = ['Enter a valid 6-digit hex color (e.g. #10B981).']
    }
    if (!/^#[0-9A-Fa-f]{6}$/.test(accentColor)) {
      errors.brand_accent_color = ['Enter a valid 6-digit hex color (e.g. #059669).']
    }

    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors)
      return
    }

    setFieldErrors({})

    try {
      await onSubmit({
        name: trimmedName,
        slug: trimmedSlug,
        organization_name: organizationName.trim() || null,
        description: description.trim() || null,
        brand_primary_color: primaryColor.toUpperCase(),
        brand_accent_color: accentColor.toUpperCase(),
        seo_title: seoTitle.trim() || null,
        seo_description: seoDescription.trim() || null,
        is_public: isPublic,
        is_published: isPublished,
      })
    } catch (error: unknown) {
      const serverErrors = extractValidationErrors(error)
      if (Object.keys(serverErrors).length > 0) {
        setFieldErrors(serverErrors)
      } else {
        setFormError(formatApiError(error))
      }
    }
  }

  return (
    <Modal
      isOpen={isOpen}
      onClose={isSubmitting ? () => undefined : onClose}
      title={mode === 'edit' ? 'Edit Status Page' : 'Create Status Page'}
      description="Configure branding, public slug, SEO metadata, and publication state."
      maxWidthClassName="max-w-xl"
    >
      {formError && (
        <div
          role="alert"
          className="mb-4 flex items-start gap-2.5 rounded-xl border border-status-error-border bg-status-error-bg px-3.5 py-3 text-sm text-status-error"
        >
          <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
          <span>{formError}</span>
        </div>
      )}

      <form
        onSubmit={(event) => void handleSubmit(event)}
        noValidate
        className="space-y-4"
      >
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label
              htmlFor="sp-name"
              className="mb-1 block text-xs font-medium text-text-primary"
            >
              Page name
            </label>
            <input
              id="sp-name"
              type="text"
              required
              disabled={isSubmitting}
              value={name}
              onChange={(event) => {
                const next = event.target.value
                setName(next)
                if (!slugManuallyEdited) {
                  setSlug(slugify(next))
                }
              }}
              placeholder="Acme Platform"
              className={cn(
                'h-10 w-full rounded-xl border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface',
                fieldErrors.name?.[0] ? 'border-status-error' : 'border-border',
              )}
            />
            {fieldErrors.name?.[0] && (
              <p className="mt-1 text-xs text-status-error">{fieldErrors.name[0]}</p>
            )}
          </div>

          <div>
            <label
              htmlFor="sp-slug"
              className="mb-1 block text-xs font-medium text-text-primary"
            >
              URL slug
            </label>
            <input
              id="sp-slug"
              type="text"
              required
              disabled={isSubmitting}
              value={slug}
              onChange={(event) => {
                setSlugManuallyEdited(true)
                setSlug(event.target.value.toLowerCase())
              }}
              placeholder="acme-platform"
              className={cn(
                'h-10 w-full rounded-xl border bg-bg-subtle px-3 font-mono text-sm text-text-primary focus:border-accent focus:bg-surface',
                fieldErrors.slug?.[0] ? 'border-status-error' : 'border-border',
              )}
            />
            {fieldErrors.slug?.[0] ? (
              <p className="mt-1 text-xs text-status-error">{fieldErrors.slug[0]}</p>
            ) : (
              <p className="mt-1 font-mono text-[11px] text-text-muted">
                /status/{slug || 'your-slug'}
              </p>
            )}
          </div>
        </div>

        <div>
          <label
            htmlFor="sp-org"
            className="mb-1 block text-xs font-medium text-text-primary"
          >
            Company / Organization name
          </label>
          <input
            id="sp-org"
            type="text"
            disabled={isSubmitting}
            value={organizationName}
            onChange={(event) => setOrganizationName(event.target.value)}
            placeholder="Acme Inc."
            className="h-10 w-full rounded-xl border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
          />
        </div>

        <div>
          <label
            htmlFor="sp-desc"
            className="mb-1 block text-xs font-medium text-text-primary"
          >
            Public description
          </label>
          <textarea
            id="sp-desc"
            rows={2}
            disabled={isSubmitting}
            value={description}
            onChange={(event) => setDescription(event.target.value)}
            placeholder="Live operational status and uptime history for Acme services."
            className="w-full rounded-xl border border-border bg-bg-subtle px-3 py-2 text-sm text-text-primary focus:border-accent focus:bg-surface"
          />
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label
              htmlFor="sp-primary-color"
              className="mb-1 block text-xs font-medium text-text-primary"
            >
              Brand primary color
            </label>
            <div className="flex items-center gap-2">
              <input
                type="color"
                aria-label="Pick brand primary color"
                value={/^#[0-9A-Fa-f]{6}$/.test(primaryColor) ? primaryColor : '#10B981'}
                onChange={(event) => setPrimaryColor(event.target.value.toUpperCase())}
                className="h-10 w-12 cursor-pointer rounded-lg border border-border bg-bg-subtle p-1"
              />
              <input
                id="sp-primary-color"
                type="text"
                value={primaryColor}
                onChange={(event) => setPrimaryColor(event.target.value)}
                className="h-10 flex-1 rounded-xl border border-border bg-bg-subtle px-3 font-mono text-sm text-text-primary focus:border-accent focus:bg-surface"
              />
            </div>
            {fieldErrors.brand_primary_color?.[0] && (
              <p className="mt-1 text-xs text-status-error">
                {fieldErrors.brand_primary_color[0]}
              </p>
            )}
          </div>

          <div>
            <label
              htmlFor="sp-accent-color"
              className="mb-1 block text-xs font-medium text-text-primary"
            >
              Brand accent color
            </label>
            <div className="flex items-center gap-2">
              <input
                type="color"
                aria-label="Pick brand accent color"
                value={/^#[0-9A-Fa-f]{6}$/.test(accentColor) ? accentColor : '#059669'}
                onChange={(event) => setAccentColor(event.target.value.toUpperCase())}
                className="h-10 w-12 cursor-pointer rounded-lg border border-border bg-bg-subtle p-1"
              />
              <input
                id="sp-accent-color"
                type="text"
                value={accentColor}
                onChange={(event) => setAccentColor(event.target.value)}
                className="h-10 flex-1 rounded-xl border border-border bg-bg-subtle px-3 font-mono text-sm text-text-primary focus:border-accent focus:bg-surface"
              />
            </div>
            {fieldErrors.brand_accent_color?.[0] && (
              <p className="mt-1 text-xs text-status-error">
                {fieldErrors.brand_accent_color[0]}
              </p>
            )}
          </div>
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label
              htmlFor="sp-seo-title"
              className="mb-1 block text-xs font-medium text-text-primary"
            >
              SEO title
            </label>
            <input
              id="sp-seo-title"
              type="text"
              value={seoTitle}
              onChange={(event) => setSeoTitle(event.target.value)}
              placeholder="Acme Platform Status"
              className="h-10 w-full rounded-xl border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
            />
          </div>
          <div>
            <label
              htmlFor="sp-seo-desc"
              className="mb-1 block text-xs font-medium text-text-primary"
            >
              SEO description
            </label>
            <input
              id="sp-seo-desc"
              type="text"
              value={seoDescription}
              onChange={(event) => setSeoDescription(event.target.value)}
              placeholder="Real-time service status and incident history."
              className="h-10 w-full rounded-xl border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
            />
          </div>
        </div>

        <div className="flex flex-wrap gap-5 border-t border-border pt-3">
          <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-text-primary">
            <input
              type="checkbox"
              checked={isPublic}
              onChange={(event) => setIsPublic(event.target.checked)}
              className="h-4 w-4 rounded border-border accent-accent"
            />
            <span>Allow public visibility</span>
          </label>
          <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-text-primary">
            <input
              type="checkbox"
              checked={isPublished}
              onChange={(event) => setIsPublished(event.target.checked)}
              className="h-4 w-4 rounded border-border accent-accent"
            />
            <span>Publish immediately</span>
          </label>
        </div>

        <div className="flex flex-col-reverse gap-2 border-t border-border pt-4 sm:flex-row sm:justify-end">
          <Button variant="secondary" size="sm" onClick={onClose} disabled={isSubmitting}>
            Cancel
          </Button>
          <Button type="submit" variant="primary" size="sm" disabled={isSubmitting}>
            {isSubmitting && <Spinner className="h-3.5 w-3.5" />}
            <span>{mode === 'edit' ? 'Save changes' : 'Create Status Page'}</span>
          </Button>
        </div>
      </form>
    </Modal>
  )
}

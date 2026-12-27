import { ChevronDown, ShieldCheck } from 'lucide-react'
import { useState } from 'react'
import { cn } from '../../utils'

export function TelegramSetupGuide() {
  const [isOpen, setIsOpen] = useState(false)

  return (
    <div className="rounded-xl border border-border bg-bg-subtle">
      <button
        type="button"
        onClick={() => setIsOpen((open) => !open)}
        aria-expanded={isOpen}
        className="flex w-full cursor-pointer items-center justify-between gap-2 px-3.5 py-2.5 text-left text-xs font-medium text-text-primary transition-colors hover:text-accent"
      >
        <span className="inline-flex items-center gap-2">
          <ShieldCheck className="h-3.5 w-3.5 text-accent" aria-hidden="true" />
          Telegram Bot Setup Instructions
        </span>
        <ChevronDown
          className={cn(
            'h-4 w-4 shrink-0 text-text-muted transition-transform duration-150',
            isOpen && 'rotate-180',
          )}
          aria-hidden="true"
        />
      </button>

      {isOpen && (
        <ol className="space-y-2 border-t border-border px-4 py-3 text-xs leading-relaxed text-text-secondary">
          <li>
            <strong className="text-text-primary">1. Create a bot:</strong> Open Telegram,
            message <code>@BotFather</code>, send <code>/newbot</code>, and follow the
            prompts.
          </li>
          <li>
            <strong className="text-text-primary">2. Copy the bot token:</strong> Keep the
            token strictly on the server—never paste it into browser forms or Git.
          </li>
          <li>
            <strong className="text-text-primary">3. Find your chat ID:</strong> Start a
            chat with your new bot, send any message, then check <code>getUpdates</code>{' '}
            or use a chat ID lookup bot to read the numeric <code>chat.id</code>.
          </li>
          <li>
            <strong className="text-text-primary">4. Set server variables:</strong> Add{' '}
            <code>TELEGRAM_BOT_TOKEN</code> and optionally <code>TELEGRAM_CHAT_ID</code>{' '}
            to <code>backend/.env</code>.
          </li>
          <li>
            <strong className="text-text-primary">5. Restart queue worker:</strong>{' '}
            Restart <code>php artisan queue:work</code> so workers load the new
            environment values.
          </li>
          <li>
            <strong className="text-text-primary">6. Verify delivery:</strong> Enter your
            chat ID above, save settings, and click <em>Send Test Telegram</em>.
          </li>
        </ol>
      )}
    </div>
  )
}

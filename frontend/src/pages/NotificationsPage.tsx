import { Bell, Mail, Send } from 'lucide-react'
import { Badge, Card, EmptyState } from '../components/ui'

const plannedChannels = [
  {
    name: 'Email Notifications',
    description:
      'Deliver downtime and recovery alerts to your administrator inbox via SMTP.',
    icon: Mail,
  },
  {
    name: 'Telegram Bot Alerts',
    description:
      'Receive instant outage and recovery notifications directly in a Telegram chat.',
    icon: Send,
  },
] as const

export function NotificationsPage() {
  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold tracking-tight text-text-primary">
          Notifications
        </h1>
        <p className="mt-1 text-sm text-text-secondary">
          Configure downtime and recovery alerting channels for your administrator
          account.
        </p>
      </div>

      <section
        aria-label="Notification channels"
        className="grid grid-cols-1 gap-4 md:grid-cols-2"
      >
        {plannedChannels.map((channel) => {
          const Icon = channel.icon
          return (
            <Card key={channel.name} className="flex flex-col justify-between gap-4 p-5">
              <div className="flex items-start justify-between gap-3">
                <div className="flex h-10 w-10 items-center justify-center rounded-xl border border-border bg-bg-subtle text-text-secondary">
                  <Icon className="h-4 w-4" aria-hidden="true" />
                </div>
                <Badge tone="neutral">Not configured</Badge>
              </div>
              <div>
                <h2 className="text-sm font-semibold text-text-primary">
                  {channel.name}
                </h2>
                <p className="mt-1 text-xs leading-relaxed text-text-secondary sm:text-sm">
                  {channel.description}
                </p>
              </div>
            </Card>
          )
        })}
      </section>

      <Card className="p-5">
        <div className="mb-4">
          <h2 className="text-sm font-semibold text-text-primary">Delivery History</h2>
          <p className="mt-0.5 text-xs text-text-muted">
            Log of alert dispatches and delivery statuses
          </p>
        </div>
        <EmptyState
          compact
          icon={Bell}
          title="No notifications sent yet"
          description="Notification channel configuration and delivery logs will become active once alerting is enabled in a future stage."
        />
      </Card>
    </div>
  )
}

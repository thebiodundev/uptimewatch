import { Layers, ShieldCheck, SlidersHorizontal } from 'lucide-react'
import { ApiStatusCard, Badge, BrandLogo, Card } from '../components/ui'

const foundationPillars = [
  {
    icon: ShieldCheck,
    title: 'Single-Administrator Focus',
    description:
      'Designed from day one as a self-hosted tool for one administrator, keeping deployment and operations straightforward.',
  },
  {
    icon: Layers,
    title: 'Versioned API & Sanctum Auth',
    description:
      'Backed by Laravel 13 under /api/v1 with JSON error handling and Sanctum SPA cookie-based administrator authentication.',
  },
  {
    icon: SlidersHorizontal,
    title: 'Adaptive Interface System',
    description:
      'Built with React, TypeScript, Tailwind CSS v4, and centralized light and dark themes synced with your OS preference.',
  },
] as const

export function WelcomePage() {
  return (
    <div className="flex flex-1 flex-col justify-center gap-10">
      <section className="mx-auto flex max-w-3xl flex-col items-center text-center">
        <Badge tone="neutral" className="mb-6">
          UptimeWatch · Administrator Console Foundation
        </Badge>

        <BrandLogo size="lg" showWordmark={false} className="mb-5" />

        <h1 className="text-3xl font-bold tracking-tight text-text-primary sm:text-5xl">
          UptimeWatch
        </h1>

        <p className="mt-3 text-lg font-medium text-accent sm:text-xl">
          Know when your website goes down.
        </p>

        <p className="mt-4 max-w-2xl text-sm leading-relaxed text-text-secondary sm:text-base">
          UptimeWatch is a self-hosted website uptime monitoring application built for
          reliable availability tracking, response-time visibility, incident history, and
          timely alerts—owned and operated entirely on your own infrastructure.
        </p>
      </section>

      <section aria-label="System connectivity" className="mx-auto w-full max-w-3xl">
        <ApiStatusCard />
      </section>

      <section aria-label="Foundation architecture" className="mx-auto w-full max-w-5xl">
        <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
          {foundationPillars.map((pillar) => {
            const Icon = pillar.icon
            return (
              <Card key={pillar.title} className="flex flex-col gap-3 p-5">
                <div className="flex h-9 w-9 items-center justify-center rounded-xl border border-accent-border bg-accent-soft text-accent">
                  <Icon className="h-4 w-4" aria-hidden="true" />
                </div>
                <h2 className="text-sm font-semibold text-text-primary">
                  {pillar.title}
                </h2>
                <p className="text-sm leading-relaxed text-text-secondary">
                  {pillar.description}
                </p>
              </Card>
            )
          })}
        </div>
      </section>
    </div>
  )
}

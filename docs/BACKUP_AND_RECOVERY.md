# Backup & Recovery Guide

This guide establishes a repeatable, secure backup and disaster-recovery procedure for **UptimeWatch**.

---

## 1. What Must Be Backed Up

1. **MySQL database (`uptimewatch`):** Contains administrator account, monitors, `monitor_checks`, `incidents`, `incident_updates`, `notification_settings`, `notification_logs`, `settings`, `status_pages`, `status_page_groups`, `status_page_services`, and `maintenance_windows`.
2. **Uploaded status page logos:** Stored under `backend/storage/app/public/status-page-logos/`.
3. **Environment secrets (`backend/.env`):** Backed up **separately** in an encrypted password manager or secrets vault—**never** bundled inside database/file backup directories or committed to Git.

---

## 2. Automated Local Private Backups (`uptimewatch:backup`)

UptimeWatch provides a safe Artisan backup command:

```bash
cd /var/www/uptimewatch/backend
php artisan uptimewatch:backup --retention-days=14
```

### Security Properties
- Writes timestamped folders (`backup-YYYYMMDD-HHMMSS/`) strictly to `backend/storage/app/private/backups/` with `0700` directory permissions and `0600` file permissions (completely outside `public/`, never web-downloadable).
- Passes MySQL credentials to `mysqldump` via a temporary `0600` `--defaults-extra-file` deleted immediately after execution—**never** via `-pPASSWORD` on the command line (invisible to `ps aux`).
- Produces `database.sql.gz` (using `--single-transaction --quick --default-character-set=utf8mb4`), `status-page-logos.tar.gz` (when logos exist), and a `manifest.json` with SHA-256 checksums.
- Logs sanitized failures via `SecretRedactor` and deletes partial failed directories cleanly.
- Never uploads to third-party storage automatically. If offsite copies are desired, sync `backend/storage/app/private/backups/` over encrypted transport (e.g. `rclone` / `restic` / `borg`) configured explicitly by the server administrator.

### Daily Cron Example (02:30 UTC)

```cron
30 2 * * * cd /var/www/uptimewatch/backend && /usr/bin/php artisan uptimewatch:backup --retention-days=14 >> /var/www/uptimewatch/backend/storage/logs/backup.log 2>&1
```

### Dry-Run Verification

```bash
php artisan uptimewatch:backup --dry-run
```

---

## 3. Verifying Backup Integrity

Regularly verify the latest backup before relying on it:

```bash
cd /var/www/uptimewatch/backend/storage/app/private/backups/backup-YYYYMMDD-HHMMSS
cat manifest.json
sha256sum database.sql.gz
gzip -t database.sql.gz
```

Confirm the `sha256sum` matches `manifest.json` and `gzip -t` exits `0`. Test restoring into a separate staging database periodically.

---

## 4. Recovery Procedures (Explicit Administrator Action Required)

Restore operations are intentionally manual to prevent accidental production data loss.

### A. Database Restore

1. Pause queue workers and put Laravel in maintenance mode:
   ```bash
   cd /var/www/uptimewatch/backend
   php artisan down
   sudo supervisorctl stop uptimewatch-worker:*
   ```
2. Restore the compressed SQL dump (using `~/.my.cnf` or interactive `-p` prompt, never inline passwords):
   ```bash
   gunzip -c /var/www/uptimewatch/backend/storage/app/private/backups/backup-YYYYMMDD-HHMMSS/database.sql.gz \
     | mysql -h 127.0.0.1 -u uptimewatch_user -p uptimewatch
   ```
3. Verify schema & pending migrations:
   ```bash
   php artisan migrate:status
   php artisan migrate --force
   ```
4. Clear stale caches, restart workers, and bring the application up:
   ```bash
   php artisan cache:clear
   php artisan config:cache
   sudo supervisorctl start uptimewatch-worker:*
   php artisan up
   ```

### B. Uploaded Logos Restore

```bash
tar -xzf /var/www/uptimewatch/backend/storage/app/private/backups/backup-YYYYMMDD-HHMMSS/status-page-logos.tar.gz \
  -C /var/www/uptimewatch/backend/storage/app/public
```

### C. Queue & Failed Job Recovery

After restoring or resolving a database/SMTP outage:

```bash
cd /var/www/uptimewatch/backend
php artisan queue:failed       # Inspect failed monitoring/notification jobs
php artisan queue:retry all    # Requeue transient failures (idempotent for notifications)
php artisan queue:restart      # Gracefully recycle active workers
```

### D. Migration Recovery

If a deployment migration fails midway:
1. Check `php artisan migrate:status` and `backend/storage/logs/laravel.log`.
2. Restore the pre-deployment backup taken immediately prior to running `php artisan migrate --force`.
3. Never run `php artisan migrate:fresh` or `migrate:reset` in production.

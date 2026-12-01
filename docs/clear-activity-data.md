# Clear activity data

Command that permanently deletes community content, notifications, appointment and feedback requests, and Heritage Letter signups. Without options it is only a **dry run** and changes nothing.

```bash
php artisan maison:clear-activity-data
```

## What it deletes

| Data | Deleted |
| --- | --- |
| Community | All posts (including official Maison posts), comments, likes, hides, reports, sessions, players, scores, chat, events, bookings, their translations, event images and chat files |
| Notifications | Every notification for everyone |
| Appointments | Appointment, consultation and contact requests |
| Feedback | All feedback |
| Heritage Letter | All signups, including waitlist and sold-out signups |

## What it keeps

Clubs, Club Corner requests, user accounts, orders, payments, products, editions, Founding Circle, content pages and settings. Brevo is not called, so Brevo contacts stay as they are.

## Before you run it

- The code must be deployed on the live server.
- Take a **full database backup** (Coolify backup or `mysqldump`). There is no restore command.
- Export the Heritage Letter CSV from the admin panel if you still need the signups. Their consent records are deleted too. [client-seo-checklist.md](client-seo-checklist.md) says real subscribers and their consent records stay, so confirm that this deletion is agreed.
- Unsubscribe links that this site already emailed stop working.
- Use an interactive terminal inside the app container. The command asks you to type a word.

## Steps on live

1. Run the dry run. If it warns that jobs are waiting in the queue, wait until they finish. The queue does not process jobs in maintenance mode.

   ```bash
   php artisan maison:clear-activity-data
   ```

2. Put the site in maintenance mode.

   ```bash
   php artisan down
   ```

3. Run the dry run again. Check `Environment`, `Database` and `Site` at the top, then the row counts, the files and the warnings.

4. Execute with the plan code that the last dry run printed.

   ```bash
   php artisan maison:clear-activity-data --execute --plan=<code>
   ```

5. Type `DELETE` in capital letters to confirm.

6. Copy the backup folder shown at the end to a safe place off the server.

7. Bring the site back.

   ```bash
   php artisan up
   ```

## Backup made by the command

Saved before anything is deleted, in `storage/app/private/activity-data-clear/<date_time>/`:

- `rows.json` holds every deleted database row.
- `files/` holds the deleted event images and chat files.

Generated match card images are deleted without a backup. The folder holds personal data, so delete it when no longer needed. If `storage/` is not a persistent volume, a redeploy removes it.

## If the command stops

| Message | Meaning and what to do |
| --- | --- |
| `Add --plan=<code>` | Nothing changed. Run the dry run and pass its plan code. |
| `The plan code does not match the current data` | Nothing changed. The data changed or the code is from another site. Run the dry run again and review it. |
| `The data changed since the dry run` | Nothing changed. Run the dry run again and review it. |
| `Aborted. Nothing was changed.` | The confirmation word was not exactly `DELETE`. |
| `Check failed: ...` | The database was rolled back and no file was removed. Do not retry until you understand the reason. |
| A database error | The database was rolled back. Fix the cause, then start again with a dry run. |
| `Could not delete ...` | The database rows are already deleted. Only the named file or folder is left; remove it by hand. |
| `Nothing to delete.` | Everything listed above is already empty. |

## Code

- `app/Console/Commands/Maintenance/ClearActivityDataCommand.php`
- `app/Services/ActivityData/ActivityDataClearPlanner.php` (the list of what gets deleted)
- `app/Services/ActivityData/ActivityDataClearExecutor.php`
- `tests/Feature/ClearActivityDataCommandTest.php`

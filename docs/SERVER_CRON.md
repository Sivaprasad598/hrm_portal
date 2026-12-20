# Server cron (scheduled jobs)

The portal needs **one** cron entry on the server, every minute. Laravel then runs each job at its own time:
biometric pulls, shift alerts, leave and shift approvals moving on, payslip drafts, reminders, recruitment mail.

Never set this up on a development PC (there `.env` has `SCHEDULER_ENABLED=false`).

## 1. Check `.env` on the server

| Line | Value |
|---|---|
| `SCHEDULER_ENABLED` | `true` (or leave the line out) |
| `MAIL_SENDING_ENABLED` | `true` only when real e-mails should go out. Without it every e-mail is dropped and noted in the log; bell notices still work. |

Once the cron runs with `MAIL_SENDING_ENABLED=true`, reminders and reports are e-mailed to employees by themselves.
Start with it off, check the result, then switch it on.

**Two copies on one database** (arowanaone.com and arowana.uk/hrm): keep the cron in one of them only, and put
`SCHEDULER_ENABLED=false` in the other. Otherwise every job runs twice.

## 2. Add the cron entry (cPanel)

cPanel → **Cron Jobs** → Common Settings: **Once Per Minute (`* * * * *`)** → Command:

```
cd /home/CPANEL_USER/public_html/arowanauk/hrm && /usr/local/bin/ea-php83 artisan schedule:run >> /dev/null 2>&1
```

- `CPANEL_USER`: the account name, shown at the top right of cPanel.
- `/usr/local/bin/ea-php83`: PHP 8.2 or newer, the version the site uses (cPanel → MultiPHP Manager). For PHP 8.2 it is
  `ea-php82`. Plain `php` may be an older version, and the jobs then stop without a message.
- On CloudLinux the path can be `/opt/alt/php83/usr/bin/php` instead.

On a server without cPanel, run `crontab -e` as the user that owns the files (not root) and add the same line with `* * * * *` in front:

```
* * * * * cd /path/to/hrm && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

## 3. Check that it runs

1. Wait two minutes, then open **Biometric → Overview** as an admin. "The scheduler is not running" must be gone.
2. Still there? Run it once and read the message. Use cPanel → Terminal, or put this in the cron for a few minutes:

```
cd /home/CPANEL_USER/public_html/arowanauk/hrm && /usr/local/bin/ea-php83 artisan schedule:run >> storage/logs/cron.log 2>&1
```

| Message | What to do |
|---|---|
| `No scheduled commands are ready to run` | It works; nothing is due in this minute |
| `require a PHP version ">= 8.2.0"` | Use the `ea-php83` path |
| `proc_open ... disabled` | Ask the host to allow `proc_open` for command-line PHP; the jobs need it |
| `Permission denied` in `storage/` | The cron runs as another user than the website: use the account that owns the files |

Take the `cron.log` line out again afterwards: the file grows every minute.

## To stop it

Delete the cron entry, or set `SCHEDULER_ENABLED=false` in `.env` (and run `artisan config:clear` if the configuration is cached).

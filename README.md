# DLi CRM

A sales CRM for a small team: one admin and a few sales reps. It keeps clients, deals, activities and follow-ups in one place, imports clients from Excel, and shows deals on a drag-and-drop pipeline board.

Built with PHP 8.3+, Laravel 13, MySQL, Blade, Bootstrap 5 and plain JavaScript. All browser libraries are stored in `public/vendor`, so the server needs no Node.js, Docker, Redis or running worker.

- [Run it on your computer](#run-it-on-your-computer)
- [Create the first admin](#create-the-first-admin)
- [Demo data](#demo-data)
- [Tests](#tests)
- [Put it on shared hosting](#put-it-on-shared-hosting)
- [Cron entry](#cron-entry)
- [Back up and restore](#back-up-and-restore)
- [Settings](#settings)
- [How it behaves](#how-it-behaves)

## Run it on your computer

You need:

- PHP 8.3 or newer (64-bit) with the extensions pdo_mysql, mbstring, zip, gd, xml, xmlreader, xmlwriter, simplexml, fileinfo and openssl
- Composer 2
- MySQL 8, or a compatible MariaDB

On Windows, check `php -v` first: some XAMPP packages contain an older PHP. Extensions are turned on by removing the `;` in front of their `extension=` line in `php.ini`.

1. Create an empty database called `dli_crm` with the character set `utf8mb4`.
2. In the project folder, run `composer install`.
3. Copy `.env.example` to `.env`, and enter the database user and password in it.
4. Run:

   ```
   php artisan key:generate
   php artisan migrate
   php artisan crm:create-admin
   php artisan serve
   ```

5. Open http://localhost:8000 and log in.

Password reset emails are not sent from your computer. They are written to `storage/logs/laravel.log`.

## Create the first admin

```
php artisan crm:create-admin
```

The command asks for a name, an email and a password of at least 10 characters. There is no default account. After that, the admin adds everyone else on the Users page and gives each person their first password.

If the only admin forgets their password and email is not set up, run the command again with a different email address.

## Demo data

To try the CRM with fictional clients, on your computer only:

```
php artisan db:seed --class=DemoSeeder
```

It adds an admin, four reps, 61 clients and their deals, and prints a new random password. It refuses to run when `APP_ENV=production`. To remove it, `php artisan migrate:fresh` empties the **whole** database, including any real data in it.

## Tests

The tests use their own database, because they empty it. Create `dli_crm_test` and give the same database user access to it, then run:

```
php artisan test
```

## Put it on shared hosting

The hosting needs PHP 8.3 or newer with the extensions above, a MySQL database, HTTPS, cron, and a Terminal or SSH.

1. **Upload the project outside the web folder**, for example to `/home/USER/crm`. Leave out `.env`, `.git` and `tests`. If the server has Composer, run this in the project folder:

   ```
   composer install --no-dev --optimize-autoloader
   ```

   If it does not, run the same command on your computer and upload the `vendor` folder too.

2. **Set the web root of the domain or subdomain to the `public` folder**, for example `/home/USER/crm/public`. The hosting panel calls this the document root. It must not be the project folder itself. As a safety net, the project folder has an `.htaccess` file that blocks every request on Apache and LiteSpeed.

3. **Create the database** and its user in the hosting panel.

4. **Copy `.env.example` to `.env`** on the server and set these values:

   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://crm.your-domain.com
   LOG_LEVEL=warning

   DB_HOST=localhost
   DB_DATABASE=...
   DB_USERNAME=...
   DB_PASSWORD="..."

   SESSION_SECURE_COOKIE=true

   MAIL_MAILER=smtp
   MAIL_SCHEME=smtps
   MAIL_HOST=...
   MAIL_PORT=465
   MAIL_USERNAME=...
   MAIL_PASSWORD="..."
   MAIL_FROM_ADDRESS=crm@your-domain.com
   ```

   `APP_URL` must be the exact address people use, because password reset links are built from it. For port 587, set `MAIL_SCHEME=smtp`.

5. **Run the setup commands** in the project folder:

   ```
   php artisan key:generate
   php artisan migrate --force
   php artisan crm:create-admin
   php artisan optimize
   ```

   After any later change to `.env`, run `php artisan optimize` again.

6. **Check the folders** `storage` and `bootstrap/cache`: PHP must be able to write to them. On most hosting this already works.

7. **Set the PHP limits** in the hosting panel: `upload_max_filesize` 12M, `post_max_size` 14M, `memory_limit` 256M, `max_execution_time` 60. With a smaller upload limit, large Excel files are refused.

8. **Add the cron entry** below, and turn on HTTPS for the domain.

9. **Test it:** log in, use "Forgot password?" to check that email arrives, and import the sample file from the Import page.

### Update it later

Back up first. Then:

```
php artisan down
# upload the new files, but keep .env and the storage folder
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan up
```

## Cron entry

One entry, every minute:

```
* * * * * cd /home/USER/crm && php artisan schedule:run >> /dev/null 2>&1
```

If the hosting has several PHP versions, write the full path of PHP 8.3, such as `/opt/alt/php83/usr/bin/php`, in place of `php`. The hosting company can tell you the path.

It deletes uploaded files that were not imported within 24 hours. Imports themselves run in the browser and do not need cron.

## Back up and restore

All CRM data is in the database. Also keep a private copy of `.env`.

Back up (it asks for the database password):

```
mysqldump --single-transaction --no-tablespaces --default-character-set=utf8mb4 -u DB_USER -p DB_NAME > crm-backup.sql
```

Restore. This **replaces** the data that is in the database now:

```
php artisan down
mysql --default-character-set=utf8mb4 -u DB_USER -p DB_NAME < crm-backup.sql
php artisan migrate --force
php artisan up
```

Without a terminal, use Export and Import in phpMyAdmin. Keep backups outside the web folder and also somewhere other than the server, and try a restore into an empty database now and then.

## Settings

`config/crm.php` holds the time zone, date formats, currency, country code, client sources and import limits. Run `php artisan optimize` after changing it on the live site.

## How it behaves

These defaults were chosen while building. They are easy to change unless noted.

**Owners and access**

- A rep sees and edits only their own clients, deals and activities. Another person's record looks the same as one that does not exist.
- A client and its open deals always have the same owner. Handing over a client moves its open deals. Won and lost deals stay with the person who closed them, so past results do not change, and then only the admin can edit them.
- The new owner can read the client's whole history. The previous owner can no longer open the client.
- Reps can correct activities they logged. Only the admin can delete them.
- At least one active admin always remains. Deactivating a user logs them out at once and asks for a new owner for their open clients.

**Clients and duplicates**

- A client needs a name, and a phone number or an email.
- The WhatsApp number is optional. When it is empty, WhatsApp chats open with the phone number.
- Duplicates are found by phone number, ignoring spaces and +91 or 0, and by email. WhatsApp numbers and deleted clients are not compared.
- The admin can save a duplicate after the warning. A rep can do so only if the matching client is their own.
- Deleting a client also deletes its deals. Restoring it brings back the deals that were deleted with it.

**Excel import**

- Up to 10 MB and 5,000 rows. Sheets that go past row 20,000 are refused even if most rows are empty.
- A row that matches two different clients is skipped when updating duplicates. Updating never changes the owner.
- An empty owner email gives the client to the admin who imports. An unknown one fails the row.
- An optional "Date added" column sets the date the client was added.
- Only the person who uploaded a file can continue that import. Keep the page open while it runs. If it closes, open the import again to continue.
- Undo, for the admin only, moves created clients to the deleted list and puts back updated ones. Clients that changed after the import are left alone and listed.
- The imported rows stay in the database as a record. The uploaded file is deleted.

**Deals and follow-ups**

- An open deal always has a next action and date. Completing it logs an activity and asks for the next one. To finish a deal, move it to Won or Lost.
- A follow-up is overdue as soon as its time has passed.
- Reopening a closed deal clears its closing date and asks for a next action.
- The board draws at most 100 cards in each column. Totals count every deal.

**Dashboard and export**

- Open pipeline and overdue follow-ups show the position now. The date range applies to won deals, win rate and activities, and starts as the current month.
- Won and lost deals count for their owner on their closing date. Activities count for the person who logged them.
- Exports use the filters of the page they start from. All text is written as text, so it cannot run as a formula.

**Dates**

- Times are stored in UTC and shown in Indian time. Changing the time zone later changes how old times are shown, not the stored moments.

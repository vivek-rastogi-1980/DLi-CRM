# DLi CRM

A sales CRM for a small team, built with Laravel 13 and MySQL. The application is being added in phases.

## Run it on your computer

You need PHP 8.3 or newer, Composer 2 and MySQL 8 (or MariaDB 10.6 or newer).

1. Create an empty database called `dli_crm`.
2. In the project folder, run `composer install` and copy `.env.example` to `.env`.
3. Enter the database user and password in `.env`.
4. Run these commands:

   ```
   php artisan key:generate
   php artisan migrate
   php artisan crm:create-admin
   php artisan serve
   ```

5. Open http://localhost:8000 and log in with the admin account you just created.

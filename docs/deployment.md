# Deployment

This guide is for one Ubuntu 24.04 server with a domain name. Nginx serves the app and passes `/api` to Laravel, so everything has one address.

The app and the API must share a domain. Two free addresses, such as one on `vercel.app` and one on `railway.app`, will not work, because browsers do not share the session cookie between them.

## First time

1. **Install the software.**
   ```bash
   sudo apt install nginx mysql-server git unzip composer php8.3-{fpm,cli,mysql,mbstring,xml,gd,curl,zip,intl}
   ```
   Install Node.js 22.12 or newer from nodejs.org. Ubuntu 24.04 has MySQL 8.0, which stopped receiving fixes from Oracle in April 2026. Use the MySQL 8.4 repository from mysql.com for a server that will stay up.
2. **Create the database** with its own user and a strong password.
   ```sql
   CREATE DATABASE nexora;
   CREATE USER 'nexora'@'localhost' IDENTIFIED BY 'a-long-random-password';
   GRANT ALL ON nexora.* TO 'nexora'@'localhost';
   ```
3. **Get the code** into `/var/www/nexora`.
4. **Configure the backend.** Copy `backend/.env.example` to `backend/.env` and set:

   | Setting | Value |
   | --- | --- |
   | `APP_ENV` | `production` |
   | `APP_DEBUG` | `false` |
   | `APP_URL`, `FRONTEND_URL` | `https://erp.example.com` |
   | `SANCTUM_STATEFUL_DOMAINS` | `erp.example.com` |
   | `SESSION_SECURE_COOKIE` | `true` |
   | `DB_…` | The database from step 2 |
   | `MAIL_…` | Your mail provider, needed for password resets |

5. **Install and build.**
   ```bash
   cd /var/www/nexora/backend
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --force          # roles only; demo data is never loaded in production
   php artisan platform:create-admin    # asks for your name, email and password
   php artisan optimize
   sudo chown -R www-data:www-data storage bootstrap/cache
   cd ../frontend && npm ci && npm run build
   ```
6. **Set up Nginx.** Copy `deploy/nginx.conf` to `/etc/nginx/sites-available/nexora`, change the domain, link it into `sites-enabled`, and get a certificate with `certbot`.
7. **Start the queue worker.** Copy `deploy/nexora-queue.service` to `/etc/systemd/system/`, then run `sudo systemctl enable --now nexora-queue`.
8. **Add the scheduler** with `sudo crontab -u www-data -e`:
   ```
   * * * * * cd /var/www/nexora/backend && php artisan schedule:run >> /dev/null 2>&1
   ```
9. **Check it.** `https://erp.example.com/up` answers 200. Sign in and create your first organization under Platform.

## Updates

Run `deploy/deploy.sh`. It pulls the code, builds, migrates, refreshes the roles and restarts the worker.

## Looking after it

- **Back up** the database and `backend/storage/app/private` every day, and practise restoring them.
- **Watch** `/up`, `backend/storage/logs` and `php artisan queue:failed`.
- **Stock check:** `stock:reconcile` runs at 02:00 and logs a critical error if a balance and its ledger disagree.
- **Never commit** `.env`. Change `APP_KEY` only with a plan, because it signs people out.

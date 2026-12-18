# Deploy ShiftFlow with Docker Compose

## Configure the first environment

1. Copy `.env.production.example` to `.env.production` outside version control. Set `APP_KEY` to a new Laravel application key, choose a strong database password, set `APP_URL` to the canonical HTTPS URL, and fill in the SMTP settings. Keep the environment file readable only by the deployment operator.
2. Place an HTTPS reverse proxy in front of `127.0.0.1:8080`. Preserve the public `Host` header and route only the intended hostname. Change `SHIFTFLOW_HTTP_PORT` if that port is in use. The production Nginx image serves only `public/` and passes the front controller to PHP-FPM.
3. Build the images and start the services. The migration service completes before web traffic, the queue, or the scheduler starts.

```bash
docker compose --env-file .env.production -f compose.production.yaml build app web
docker compose --env-file .env.production -f compose.production.yaml up -d --wait
docker compose --env-file .env.production -f compose.production.yaml ps --all
```

Check `/up` through the HTTPS proxy. It checks Laravel boot and database connectivity. Review `docker compose --env-file .env.production -f compose.production.yaml logs app queue scheduler` and run `php artisan schedule:list` in the application container to confirm that accruals and approval reminders are registered.

## Provision the first organization

```bash
docker compose --env-file .env.production -f compose.production.yaml exec app \
  php artisan shiftflow:provision-admin "Example Studio" admin@example.com --timezone=Europe/Warsaw
```

The command creates an organization and sends a password setup link. The administrator verifies their email when signing in. Check that the setup and verification messages arrive at an address controlled by the deployment operator. Submit a test request to verify that the queue sends a review notification. Use the development Compose file and seeders for demonstration accounts.

## Back up and verify a restore

Keep a database dump, the private file archive, and a securely stored copy of the deployment secrets. The secrets include the application key. Use separate storage for backups and apply the organization's retention policy.

During a maintenance window, stop write traffic, the queue and the scheduler, and pause any administrative commands. Capture the database and files while writes are paused. Store both files in a protected directory outside the repository.

```bash
umask 077
docker compose --env-file .env.production -f compose.production.yaml stop web queue scheduler
docker compose --env-file .env.production -f compose.production.yaml exec -T db sh -c \
  'pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB"' > shiftflow.dump
docker compose --env-file .env.production -f compose.production.yaml exec -T app \
  tar -C /app/storage/app/private -czf - . > shiftflow-private.tar.gz
docker compose --env-file .env.production -f compose.production.yaml up -d --wait
```

Verify both artifacts by restoring them to a new database and empty private directory in an isolated environment. This example uses a database name reserved for restore verification. It fails if that name already exists.

```bash
docker compose --env-file .env.production -f compose.production.yaml exec -T db sh -c \
  'createdb -U "$POSTGRES_USER" shiftflow_restore_check'
docker compose --env-file .env.production -f compose.production.yaml exec -T db sh -c \
  'pg_restore --exit-on-error --no-owner --no-acl -U "$POSTGRES_USER" -d shiftflow_restore_check' < shiftflow.dump
mkdir restored-private
tar -xzf shiftflow-private.tar.gz -C restored-private
```

Compare organization and request counts against the backup source and verify that an attachment can be retrieved from the restored files. Rehearse switching the isolated application to the restored database before using a backup for recovery.

References: [Laravel deployment](https://laravel.com/php/docs/deployment), [PostgreSQL pg_dump](https://www.postgresql.org/docs/17/app-pgdump.html), and [PostgreSQL pg_restore](https://www.postgresql.org/docs/17/app-pgrestore.html).

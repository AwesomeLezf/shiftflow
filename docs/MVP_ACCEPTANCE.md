# MVP acceptance

Run the full test suite and type checks from the repository root.

```bash
php artisan test --compact
vendor/bin/phpstan analyse --no-progress --debug --memory-limit=512M
npm run types:check
```

The feature tests use SQLite by default. To exercise PostgreSQL in the development Compose stack, create a dedicated database and explicitly select it for each run. The suite resets the selected database at startup.

```bash
docker compose exec -T db sh -lc 'createdb -U "$POSTGRES_USER" shiftflow_sf19_test'
docker compose exec -T -e APP_ENV=testing -e DB_CONNECTION=pgsql -e DB_DATABASE=shiftflow_sf19_test -e DB_URL= app php artisan test --compact
```

Run `php artisan test --compact --filter=MvpAcceptanceTest` to exercise the complete leave workflow.

| Role | Expected outcome |
| --- | --- |
| Administrator | Enable recurring holidays, import the same XML file twice, post the annual grant twice, configure team-specific approvals, and keep confidential HR fields outside the employee and manager views. |
| Employee | See one working day for 24–28 December in the company holiday calendar, reserve it from the shared balance, receive the final decision, and cancel the approved request before it starts. |
| Team manager | Find the assigned request in the queue, approve its first step once, and leave the amount reserved until the final decision. |
| Administrator in a second organization | Receive `404` for the first organization's request, HR profile, and balance. |

The focused tests also cover monthly accrual, carryover, manual corrections, reminders, saved views, attachment permissions, and time-zone boundaries.

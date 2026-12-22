# ShiftFlow

ShiftFlow is a web app for employee leave management. Administrators configure leave types, balances, and approvers. Employees preview and submit requests, and assigned approvers can approve or reject them with a comment.

The MVP acceptance scenarios are complete through SF-19. The core workflow runs locally with seeded demo accounts for all three roles. The SF-20 production stack and restore procedure were verified locally.

## What works today

- **Employee workspace** — preview the cost of a request in working days or hours, submit it, and track its status, balance impact, and decision history.
- **Team workspace and approvals** — team managers can switch between their personal and team views. Assigned approvers get a queue of pending requests, regardless of their workspace role.
- **Administration** — manage employees, teams, positions, locations, and contract types. Set the working week and default annual allowances on leave types. Each leave type can use its own balance, share another balance, or have no limit.
- **Notifications** — get an in-app update and an email when a request is submitted, assigned for review, or decided.
- **Leave policies** — configure effective-dated accrual rules, preview annual or monthly grants, and record a calculation for review.
- **Balances** — post scheduled accruals and annual carryover, record manual adjustments with reasons, and review balance history.
- **Company holiday calendar** — enable recurring Polish public holidays and add company days off manually or from XML.
- **Team calendar** — see approved absences, applicable holidays, and daily availability in month, week, or agenda views. Filter by team, employee, event status, or visible leave type.
- **Approval workflows** — save versioned team and location rules, assign individual or group steps with substitute approvers, and enable automatic approval for selected rules.
- **Request rules** — configure warnings or blocks per leave type for duration, notice, backdating, hire date, weekly limits, and substitutes. Leave types can also enable reasons and private attachments.
- **Withdrawals and reminders** — release pending reservations, refund approved leave before it starts, and remind current approvers about overdue decisions.
- **People directory** — search active colleagues by name or team and find work contacts and team managers.
- **HR profiles** — configure categories, typed fields, per-role access, and a field value history.
- **Administration overview** — reopen private employee views and review pending requests, balance totals, and upcoming birthdays or work anniversaries.
- **English and Polish** — English is the default. Each account saves its language preference.

Laravel scopes each request to its organization and checks who can view or decide it. Preview and submission share the same calculation. Submission reserves the amount in the relevant annual balance. Approval records usage once, and rejection releases the reservation.

## Tech stack

Laravel 13, PHP 8.4 in Docker, PostgreSQL 17, Vue 3, TypeScript, Inertia 3, Tailwind CSS 4, and shadcn/vue. Docker Compose runs Laravel, Vite, PostgreSQL, a queue worker, and the Laravel scheduler as separate services.

## Run locally

Start Docker with the Compose plugin. On a fresh checkout, run:

```bash
git clone https://github.com/AwesomeLezf/shiftflow.git
cd shiftflow
cp .env.example .env
docker compose build app
docker compose run --rm --no-deps app composer install --no-scripts
docker compose run --rm --no-deps app php artisan package:discover
docker compose run --rm --no-deps app php artisan key:generate
docker compose run --rm --no-deps app npm ci
docker compose up -d --wait db
docker compose run --rm --no-deps app php artisan migrate --seed
docker compose up -d --wait
```

Open [ShiftFlow at localhost:8000](http://localhost:8000). For later sessions, start the services with `docker compose up -d --wait`. PostgreSQL keeps its data in a named volume.

| Demo role | Email |
| --- | --- |
| Administrator | `admin@example.com` |
| Team manager | `manager@example.com` |
| Employee | `test@example.com` |

The local seeder creates all three accounts with the password `password` on a fresh database.

The queue worker writes local email messages to `storage/logs/laravel.log` with `MAIL_MAILER=log`. The scheduler posts accruals and carryover daily at 00:15 UTC. To run it for the demo organization on demand, use `docker compose exec app php artisan leave:accrue --organization=shiftflow-demo`.

## Try the leave workflow

1. Sign in as the administrator. In **Administration → Leave setup**, create a leave type in days with its own balance. Set a default annual allowance of 20 days and assign the demo team manager as approver. Choose whether to prorate the first year from the hire date or grant the full allowance from that date. To make an exception, open the employee’s balance and record an adjustment.
2. Sign in as the employee. In **My workspace → New request**, choose the type, enter a weekday date range within that year, preview the deduction, and submit the request.
3. Sign in as the team manager. In **Approvals**, open the request and approve or reject it. The employee can see the outcome and any comment under **My requests**.

## Company holiday calendar

Go to **Administration → Leave setup → Company holiday calendar**. Create the calendar and enable recurring Polish public holidays once. Fixed holidays repeat by day and month, and movable holidays are calculated from Easter. The built-in rules follow the [Polish public holidays act](https://eli.gov.pl/eli/DU/2025/296/ogl/pol) as published in 2025.

Add company-specific days off manually or import a file using **Import XML**. Use one full date per entry. Already saved entries with the same date are kept. An XML file can contain up to 1,000 entries and be up to 256 KB.

```xml
<holidays>
    <holiday date="2027-01-02" name="Company day off" />
</holidays>
```

The calendar applies to everyone in the organization. If the organization previously had several calendars, the first one created now applies company-wide. Data from the other calendars remains in storage. Calendar changes affect new requests, while submitted requests keep the amount recorded at submission.

## Tests

```bash
docker compose exec app php artisan test
docker compose exec vite npm run types:check
```

Feature tests cover organization boundaries, shared and cross-year balances, overlapping requests, and repeat approval attempts.

## Project docs

- [MVP acceptance](docs/MVP_ACCEPTANCE.md) covers the cross-role scenario and PostgreSQL test run.
- [Deployment guide](docs/DEPLOYMENT.md) covers the production Compose stack, the first administrator, and backup restoration.
- [Technical backlog](docs/MVP_TECHNICAL_BACKLOG.md) records the MVP milestones and acceptance criteria.
- [Interactive UI mockups](docs/mockups/README.md) show the planned interface and use sample data.
- [Commit conventions](AGENTS.md#commit-history)

## License

[MIT](LICENSE)

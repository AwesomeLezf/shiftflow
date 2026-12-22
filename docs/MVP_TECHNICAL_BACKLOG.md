# ShiftFlow MVP Technical Backlog

The first release covers **Leave** and **People**. Start with one complete flow. An administrator sets up a team and a leave balance, an employee submits a request, a manager makes a decision, and the employee sees the outcome and balance. Then extend the same flow with leave policies, public holidays, additional approval steps, and HR settings. [UI mockups](mockups/README.md)

## Architecture

| Area | Approach |
|---|---|
| Application | The official Laravel Vue Starter Kit provides Vue 3, TypeScript, Inertia, and shadcn/vue. One application, one deployment, and one Laravel session serve all workspaces. [Laravel Starter Kits](https://laravel.com/starter-kits) |
| Backend | Laravel handles validation, permissions, policy and workflow selection, working days, and balance calculations. Application routes serve pages. Interactions such as calculation previews and calendar events can use internal JSON endpoints on the same session. |
| Frontend | Vue renders pages and forms. Tailwind CSS and shadcn/vue provide shared components. FullCalendar displays events from Laravel and has an agenda view for small screens. |
| Data | PostgreSQL stores data with an explicit organization boundary. Start with one pilot organization. Support for multiple organizations in a single deployment remains a product decision. |
| Local development | Docker Compose runs Laravel, Vite, and PostgreSQL. The PHP image, service network, and named database volume are defined in the repository. |
| Background jobs | Laravel handles emails, reminders, recurring accruals, and carryover. Balance jobs support retries without double counting. Decision notifications are sent after the database transaction commits. |
| Languages | English is the default and Polish ships in the MVP. Translate interface text, validation, and notifications as each feature is built. Interpret leave dates using the employee's calendar and time zone. |

The MVP uses password authentication. Administrators will create employee accounts. Slack, Google sign-in, calendar sync, other imports, exports, the public API, and optional MCP support are post-MVP.

## Domain model and permissions

| Area | Data |
|---|---|
| Organization | Organizations, locations, time zones, contract types, positions, accounts, employee profiles, teams, memberships, and manager assignments. |
| Leave | Leave types, balance sources, policy versions, work schedules, holiday calendars, balance periods, and entries for accrual, usage, refunds, and adjustments. |
| Requests | Dates, units, estimated deductions, recorded balance changes, workflow versions, approval steps, substitutes, comments, attachments, and history. |
| HR | Field definitions and categories, profile values, read and edit permissions, change history, and saved administrator list views. |

- Each employee has one account and profile in their organization. Managers and administrators can request their own leave. The workspace switcher changes the view, while Laravel checks permission for every action.
- Managers can see permitted data for the teams they manage. Approvers can see their assigned steps. Administrators configure the organization and can approve requests when the workflow assigns them a step.
- Check that teams, people, policies, calendars, and requests belong to the same organization. Apply visibility rules to calendars, HR fields, history, notifications, and files.

## Implementation order

Each stage ends with a working scenario. Use the task IDs to reference work in GitHub Issues.

### 1. Application foundation

The local Docker Compose environment is available. See the [README](../README.md) for daily startup.

| ID | Work | Acceptance criteria |
|---|---|---|
| SF-01 | **Laravel.** Set up the starter, database, migrations, and environment. **Vue.** Set up Vite, TypeScript, Tailwind CSS, shadcn/vue, shared layout, and interface components. **Docker.** Add Compose, a development Dockerfile, and local startup documentation. | Compose starts the app after setup. A developer can run migrations, sign in with a demo account, and restart the services without losing database contents. |
| SF-02 | **Laravel.** Add organizations, employee profiles, account activity checks, and workspace authorization. Use the existing session and sign-out flow. Define account setup and password reset. **Vue.** Add permission-aware navigation and workspace switching. | Each role sees the appropriate workspaces. Administrators and managers switch views on the same account. Laravel denies a direct request to a workspace the account cannot access. |
| SF-03 | **Laravel.** Store the preferred language and localize server messages. **Vue.** Add English and Polish dictionaries, a language switcher, and locale-aware dates and numbers. | The first sign-in uses English. A user who selects Polish keeps that preference on subsequent visits. |

### 2. Organization setup and initial data

| ID | Work | Acceptance criteria |
|---|---|---|
| SF-04 | **Laravel.** Add locations, time zones, contract types, positions, profile management, and teams. Allow multiple team memberships and explicit manager assignments. **Vue.** Build settings, Employees, employee profiles, Teams, and Positions. | An administrator creates an account, sets a role and position, and adds the employee to a team. The list and profile both reflect those changes. |
| SF-05 | **Laravel.** Add leave types in days or hours, including types with their own balance, a shared balance, or no limit. Add annual balances, a basic working calendar, and single-step approval. Default allowances now live on leave types, with individual adjustments in balance history. **Vue.** Build Leave types, balance setup, and the initial workflow editor. | An administrator can configure a sample leave type, balance, and approver from the UI. Demo data includes all three roles. |

### 3. Request submission and approval

| ID | Work | Acceptance criteria |
|---|---|---|
| SF-06 | **Laravel.** Use the same days or hours calculation for previews and submission. Validate the type, date range, balance, and overlapping requests for the employee. Save the request, reservation, and assigned step in one transaction. **Vue.** Build Overview, New request, and the deduction and balance summary. | All three roles can submit their own requests. The form shows field errors. The submitted result agrees with the preview when the inputs and balance still match. |
| SF-07 | **Laravel.** Add request lists, details, history, the assigned approval queue, and approval or rejection with a comment. Apply the decision and balance change in one transaction and prevent duplicate decisions. **Vue.** Build My requests, Request details, Team workspace, and Approvals. | Only one decision can succeed for a step. Rejection releases the reservation and final approval records the deduction once. |
| SF-08 | **Laravel.** Send in-app and email notifications on submission and decision. Check permissions when a request link is opened from email. **Vue.** Build the notification list, submission confirmation, and queue refresh. | The employee receives the decision and the manager can open the correct assigned request from a notification. |

**First milestone.** Demonstrate a complete request with a manually assigned balance and a single approval step. The remaining stages extend this flow.

### 4. Policies, balances, and holiday calendars

| ID | Work | Acceptance criteria |
|---|---|---|
| SF-09 | **Laravel.** Select an applicable policy version by contract, work schedule, tenure, team, and location. Calculate annual allowances, monthly or annual grants, proration, and carryover limits. **Vue.** Build Leave policies with a server-calculated preview. | Previewing and recording an agreed example produce the same result. Overlapping rules resolve deterministically or are flagged during configuration. |
| SF-10 | **Laravel.** Record accruals, carryover, manual adjustments with reasons, and usage. Schedule recurring jobs. Use transactions for available balances and reservations, including shared balances. **Vue.** Build Balances, the balance history, and the profile adjustment form. | Rerunning accrual for the same period does not add another grant. Concurrent requests cannot exceed the available balance. History explains the current balance. |
| SF-11 | **Laravel.** Store annual holiday calendars, preview imports, prevent duplicates, and allow manual days off. Assign calendars to employees or locations and use them in request calculations. **Vue.** Build Holiday calendars, year and calendar selectors, Preview import, and the import result. | The preview shows new and existing dates. Repeating an import does not duplicate entries. The request calculation excludes days off in the assigned calendar. |
| SF-12 | **Laravel.** Configure working days and hours, serve events within the requested date range, and limit data by organization, team, role, and leave type. **Vue.** Add FullCalendar month and week views, a mobile agenda, filters, and a legend. | The calendar shows holidays, availability, applicable statuses, and substitutes. The response exposes only the details the viewer can access. |

### 5. Full approval workflows and request rules

| ID | Work | Acceptance criteria |
|---|---|---|
| SF-13 | **Laravel.** Configure and version workflows by leave type, team, and location. Add ordered steps, individual or group approvers, substitutes, and automatic approval. Resolve overlapping configurations and handle missing approvers. **Vue.** Build Approval workflows with controls to add, remove, and reorder steps. | An intermediate approval forwards the request to the next step. Usage is posted after final or automatic approval. Workflow changes preserve the history of submitted requests. |
| SF-14 | **Laravel.** Add warnings and blocking rules for request length, advance or retroactive filing, start date, weekly limits, and substitutes. Apply visibility to reasons and comments and use private uploads if attachments are enabled. **Vue.** Add conditional request fields and conflict previews. | A warning allows submission. A blocking rule explains what to fix. Fields and files are available according to permissions. |
| SF-15 | **Laravel.** Add withdrawal according to the agreed rules, restore or release the balance as appropriate, track approvals, and send reminders. **Vue.** Add states, a decision timeline, and withdrawal confirmation. | Withdrawal cannot issue a duplicate refund. A substitute sees assigned requests during the appropriate period. |

### 6. People module and workspaces

| ID | Work | Acceptance criteria |
|---|---|---|
| SF-16 | **Laravel.** Expose allowed directory fields within the organization and support search, team filters, and pagination. **Vue.** Build People and a contact card with work details and the team manager. | An employee can find a colleague by name. Directory responses omit private fields. |
| SF-17 | **Laravel.** Add HR field categories and types, stored values, read and edit permissions, and change history. **Vue.** Build HR fields, the permission matrix, and profile fields. | Employees see allowed fields on their profile, managers see allowed fields for managed teams, and administrators see allowed organization fields. Editing requires read access. History records the actor, date, and change. |
| SF-18 | **Laravel.** Save private administrator views with filters and columns. Add birthdays, anniversaries, request and balance summaries, and reminders. **Vue.** Build saved Employees views, role dashboards, and relevant filters for person, team, state, type, or date. | An administrator can reopen a saved view and see upcoming birthdays and anniversaries. Managers can see current availability and assigned requests. |

### 7. MVP acceptance and first deployment

| ID | Work | Acceptance criteria |
|---|---|---|
| SF-19 | **Laravel and Vue.** Cover organization boundaries, roles, HR fields, shared balances, duplicate decisions, accrual and import retries, days off, time zones, multiple steps, withdrawals, and notifications in the acceptance scenarios. | The complete scenario works for each role. Restricted actions and confidential records are inaccessible without permission. |
| SF-20 | **Vue.** Finish responsive layouts, keyboard navigation, focus, loading and error states, empty states, and English and Polish copy. **Laravel.** Deploy migrations, queue workers, the scheduler, mail, private file storage, error logging, and backups. | The MVP works on the target desktop and mobile browsers. The team can set up the first organization, confirm notification delivery, and restore data from a backup. |

## Decisions by stage

| Stage | Decision | Working proposal |
|---|---|---|
| SF-01–02 | Database, tool versions, and organization scope | Laravel Vue Starter Kit and PostgreSQL. One pilot organization with an organization identifier in the data model. |
| SF-05–07 | Reservations and units | Reserve balance at submission. Convert the reservation to usage at final approval. Agree on precision, conversions, and partial-day requests in hours. |
| SF-09–10 | Accrual details | Agree on rounding, incomplete months, grant timing, carryover spending order, balance periods, and schedule changes during the year. Mockup figures illustrate the UI. |
| SF-11 | Holiday source and coverage | Start with Poland. Choose a source and year range, verify the dates, and define how calendar edits affect requests already recorded. |
| SF-13 | Multiple matching workflows or approvers | Set deterministic workflow precedence, one recorded decision per group step, substitute routing, and an assigned approver for requests submitted by managers or administrators. |
| SF-14–15 | Attachments and withdrawal | Attachments are optional per leave type. A pending request can be withdrawn. Agree on how to cancel an approved request. |

Implementation sequence: SF-01 → SF-02 → SF-03, then SF-04 and SF-05 to prepare the first end-to-end request.

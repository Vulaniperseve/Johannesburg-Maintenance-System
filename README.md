# Johannesburg Infrastructure Maintenance System (JIMS)

A database-driven web app for municipal maintenance. Citizens report broken infrastructure
(potholes, streetlights, burst pipes, blocked drains…), the request is routed to the right
department, staff assign technicians and log repairs, and citizens track progress with a
reference number.

**Stack:** PHP 8 · MySQL / MariaDB · Bootstrap 5 · XAMPP

> Portfolio project with fictional people and requests. Not an official City of Johannesburg service.

![Home page](docs/images/home.png)

## What it does

| Who | Feature |
|---|---|
| Citizen | **Report an issue**: choose the asset (e.g. *Streetlight – Ponte City Area*), the issue type and priority. Returning citizens are recognised by phone number. Gets a reference number. |
| Citizen | **Track a request** with reference number + phone number: status, assigned technicians and repair history (repair costs stay internal). |
| Staff | **Dashboard**: requests by status, workload and repair cost per department, average turnaround, filters by status and department. |
| Staff | **Manage a request**: assign a technician from the right department, change the status, log repair work (notes, cost, completed or follow-up). |

| Report an issue | Track a request |
|---|---|
| ![Report](docs/images/report.png) | ![Track](docs/images/track.png) |

| Staff dashboard | Manage a request |
|---|---|
| ![Dashboard](docs/images/admin.png) | ![Request](docs/images/admin_request.png) |

## Database design

8 related tables in `sql/schema.sql`:

```
location ─┬─< citizen ──────────< maintenance_request >── department ─< technician
          ├─< department                 │    │                              │
          └─< asset ─────────────────────┘    ├─< technician_assignment >────┤
                                              └─< maintenance_history >──────┘
```

Rules are enforced **in the database**, not only in PHP:

- **Foreign keys** between all tables; `ENUM`s for priority and status.
- **Unique constraints**: one phone number / email per citizen, and the same citizen can't report the same issue on the same asset twice in one day.
- **Trigger `update_request_after_repair`**: logging a repair with status *Completed* closes the request automatically.
- **Trigger `check_completion_date_before_insert`**: rejects a completion date earlier than the assignment date.
- **Stored procedure `assign_technician_to_request`**: creates the assignment and sets the request to *Assigned* in one call (used by the staff page).
- **Stored procedure `count_pending_requests`**: cursor-based count shown on the dashboard.

Example reporting query (from the dashboard): workload and repair cost per department

```sql
SELECT d.DepartmentName,
       COUNT(DISTINCT r.RequestID)                               AS requests,
       SUM(r.Status <> 'Completed' AND r.Status <> 'Cancelled')  AS open_requests,
       COALESCE(SUM(mh.RepairCost), 0)                           AS repair_cost
FROM department d
LEFT JOIN maintenance_request r ON r.DepartmentID = d.DepartmentID
LEFT JOIN (SELECT RequestID, SUM(RepairCost) AS RepairCost
           FROM maintenance_history GROUP BY RequestID) mh ON mh.RequestID = r.RequestID
GROUP BY d.DepartmentID
ORDER BY requests DESC;
```

## Security

- All SQL uses **prepared statements** (no string-built queries with user input).
- All output is **HTML-escaped**; a test checks that a `<script>` in a description is shown as text.
- **CSRF tokens** on every form that changes data.
- Staff password checked with `password_verify` (bcrypt hash in config); session ID regenerated on login.
- Citizens can only see a request if the **phone number matches**.
- Database password lives in `config.php`, which is **not committed** (`config.example.php` is the template).

## Run it locally (XAMPP)

1. Copy the folder into `C:\xampp\htdocs\` and start **Apache** and **MySQL**.
2. Create the database with sample data:
   ```
   mysql -u root -p < sql/schema.sql
   ```
   This creates a new database called `jims_db`.
3. Copy `config.example.php` to `config.php` and set your MySQL password.
4. Open http://localhost/Johannesburg-Maintenance-System/
5. Staff login demo password: `jims-demo-2026` (change the hash in `config.php` for anything real).

Try tracking request **2** with phone **0723456789**.

## Tests

`tests/e2e.sh` runs 35 end-to-end checks with `curl` against a freshly loaded database: every page loads,
invalid reports are rejected and not saved, issues are routed to the right department, duplicate reports
and missing CSRF tokens are refused, HTML is escaped, tracking needs the right phone number, staff
pages need a login, wrong-department technicians are refused, and the trigger completes a request.

```
php -S 127.0.0.1:8091 -t .          # in one terminal
MYSQL_PWD=yourpassword bash tests/e2e.sh
```

## Project structure

```
index.php                 home page with live numbers
pages/report.php          report an issue (citizen + request saved in one transaction)
pages/track.php           track a request
pages/admin.php           staff login and dashboard
pages/admin_request.php   assign technicians, change status, log repairs
pages/about.php, contact.php
php/db.php                connection, helpers, routing rules (asset type → department)
includes/                 shared header and footer
sql/schema.sql            tables, triggers, procedures, sample data
tests/e2e.sh              end-to-end tests
```

## Possible next steps

- Separate staff accounts and roles (department managers vs. technicians)
- Photo upload with the report, and a map of open requests using the stored coordinates
- Email/SMS notification when the status changes

# Usage billing

A Laravel 13 backend that meters customer usage against a subscription plan and invoices it. Merchants are tenants, and each one has its own plans, customers and API key.

## Run it

Needs PHP 8.3+ and Composer. SQLite is the default, so there is no database to set up.

```bash
composer run setup         # packages, .env, app key, migrations, demo data
php artisan serve
php artisan queue:work     # second terminal
php artisan schedule:work  # third terminal, optional
```

`setup` is for a fresh copy. To start again, run `php artisan migrate:fresh --seed`.

Open http://localhost:8000 and load one of the demo merchants:

| ID | Merchant | API key | Shows |
| --- | --- | --- | --- |
| 1 | Acme Corp | `acme-demo-key` | Mixed plans, a mid-month upgrade, two churn risks |
| 2 | Globex | `globex-demo-key` | Every customer over the allowance |
| 3 | Sunrise Telecom | `sunrise-demo-key` | Three of four customers are churn risks |
| 4 | Fresh Start Foods | `fresh-demo-key` | New merchant with little data |

For MySQL or MariaDB, set the `DB_*` values in `.env` before `composer run setup`. For Redis, set `CACHE_STORE=redis` and `QUEUE_CONNECTION=redis`. Tests: `php artisan test`.

## Try it

```bash
# Record usage. Send it twice: the first returns 201, the second 200 with the same id.
curl -X POST localhost:8000/usage \
  -H "Authorization: Bearer acme-demo-key" -H "Idempotency-Key: demo-1" \
  -H "Content-Type: application/json" -d '{"customer_id": 1, "units": 500}'

php artisan usage:aggregate   # roll raw events up into daily totals
php artisan billing:run       # invoice last month, which the seeder leaves open

curl localhost:8000/merchants/1/dashboard   -H "Authorization: Bearer acme-demo-key"
curl localhost:8000/customers/6/invoices    -H "Authorization: Bearer acme-demo-key"
```

Customer 6 upgraded in the middle of last month, so that invoice has two lines.

| Method | Path | Purpose |
| --- | --- | --- |
| POST | `/usage` | Record usage. Needs an `Idempotency-Key` header. `usage_date` is optional |
| GET | `/merchants/{id}/dashboard` | Dashboard data |
| GET, POST | `/plans` | List and create plans |
| PATCH | `/plans/{id}` | Edit a plan |
| POST | `/customers` | Create a customer |
| POST, PATCH | `/customers/{id}/subscription` | Subscribe, change plan (`plan_id`) |
| GET | `/customers/{id}/invoices` | Invoices with their lines |

Money is in integer paise. Overage rates are in millionths of a rupee per unit, because per-call prices are often below one paisa: Rs 0.12 is `120000`.

## Schema

```
merchants ─┬─ plans
           └─ customers ─┬─ subscriptions ─┬─ subscription_periods (plan, from, to)
                         │                 └─ billing_cycles ── invoices ── invoice_lines
                         ├─ usage_events   (raw, append only)
                         └─ daily_usage    (one row per customer per day)
```

- `subscription_periods` records which plan applied on which days. A plan change closes one row and opens another, so history is never overwritten.
- `billing_cycles` holds the dates being billed. `invoices.billing_cycle_id` is unique, so the database itself prevents a second invoice.

Three things are deliberately denormalised:

- `daily_usage` can always be rebuilt from `usage_events`. The dashboard reads only this table.
- `invoice_lines` copies the plan's name and prices, so editing a plan cannot change an issued invoice.
- `subscriptions.billed_through` lets the usage endpoint reject closed dates without looking at invoices.

### At 50 lakh events and beyond

`usage_events` has two secondary indexes, and each has one job:

- unique `(customer_id, idempotency_key)` makes retries safe.
- `(customer_id, usage_date, units)` covers the aggregation query, which never reads the table rows.

I loaded 66 lakh events for 8 customers into MariaDB 11.4 on a laptop, which is far more per customer than real traffic would be. Table data was 415 MB and indexes 461 MB. Median times, measured inside PHP without HTTP:

| Operation | Time |
| --- | --- |
| Record one event | 1.3 ms |
| Aggregate 4 days for all 8 customers, about 5 lakh events | 85 ms |
| Invoice one customer from about 4.9 lakh raw events | 245 ms |
| Dashboard | 3 ms |

Two concurrency checks on the same data: 8 processes sending the same 50 keys stored exactly 50 events, and an invoice generated while 4 processes were writing to that cycle billed exactly the units stored.

To load the data yourself, on MySQL or MariaDB: `php artisan db:seed --class=BulkUsageSeeder`.

What I would change as it grows:

1. **Partition `usage_events` by month on `usage_date`.** Old months can then be dropped instead of deleted. MySQL requires the partition column in every unique key and does not allow foreign keys on partitioned tables. The unique key would become `(customer_id, idempotency_key, usage_date)`, so clients would have to send `usage_date` on every call. Without it, a retry after midnight would count twice. That cost is not worth paying at 50 lakh rows, so it is not done here.
2. **Archive raw events** once their cycle is invoiced and any dispute window has passed. `daily_usage` stays.
3. **Batch the writes.** If single inserts become the limit, accept events onto a queue or stream and insert them in bulk. The unique key keeps that safe too.

## How it works

**Recording usage.** The endpoint inserts one row and lets the unique index decide whether it is a retry, so two simultaneous retries cannot both count. Reusing a key with different data returns 409. There is no running total on the customer row, because every write for a busy customer would queue behind it.

**Aggregation.** `usage:aggregate` runs hourly and queues one job per 500 customers. Each job re-reads the last few days and replaces the totals, so it can be repeated safely and picks up late events.

**Invoicing.** `billing:run` runs daily at 00:15 and queues one job per finished cycle. The job locks the subscription, rebuilds that cycle's daily totals from raw events, writes the invoice and opens the next cycle, all in one transaction. Usage writes take a shared lock on the same row. An event is therefore either on the invoice or rejected, never accepted and left unbilled.

**Proration and overage**, for each run of days on one plan:

```
base      = price     × days / days in full period     (nearest paisa)
allowance = included  × days / days in full period     (rounded up)
overage   = max(0, used − allowance) × rate            (nearest paisa)
```

**Plan cache.** All plans of a merchant are cached under `merchant:{id}:plans` for 10 minutes. Saving or deleting a plan clears that key after the transaction commits. A reader that loaded the old row just before the commit can still write it back afterwards, and the 10 minute expiry limits how long that lasts. Bulk updates that skip Eloquent events must call `PlanCatalog::forget()`. Invoices read plans from the database and never from the cache, because an invoice is permanent. Use a store shared between processes (database or Redis), as the array store would not be cleared in other workers.

**Rate limit.** 120 requests a minute per merchant, the figure in the wireframe. Real metering traffic needs more: set `USAGE_RATE_LIMIT`.

## Assumptions

- **Cycles follow the calendar** (month or year). The brief mentions subscriptions that start mid-cycle, which can only happen with calendar cycles.
- **A plan change applies to the whole day it is made**, and each part of the cycle is billed with its own prorated price and allowance. Unused allowance does not carry over between the parts.
- **Switching between monthly and yearly** ends the current cycle the day before and starts a new one.
- **Editing a plan's price** affects cycles that are not yet invoiced. To keep existing customers on the old price, create a new plan.
- **Base price is billed at the end of the cycle**, together with overage, as the brief describes.
- **Late usage** is accepted for 3 days, unless that day has already been invoiced.
- **Churn risk** compares the finished days of this month with the same days of last month. Against all of last month, almost every customer would look like a risk in the first weeks.
- **Projected overage** extends each customer's daily average to the end of their cycle.
- **Top customers** are ranked by this month's usage, as the requirement says. The wireframe says "this cycle", which differs only for yearly plans.
- Days are UTC and the only currency is INR.

Not included: cancellation, taxes, payments, refunds, merchant sign-up and API key rotation.

## AI use

Built with Claude Code. The prompts are in [`prompts/`](prompts/README.md).

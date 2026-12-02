# 0002. Faster home screen widgets

**Date**: 2026-12-02
**Status**: In Progress

## Summary

The home screen at `/admin` is slow because its two charts run 36 count queries and Filament reruns them every 5 seconds while the page is open. We stop the automatic refresh, make each chart one query, and let the sold plots card reuse the stored sidebar number from spec 0001. The same change fixes three wrong numbers on the screen today. No migration, no cache, no new setting.

## Context

The dashboard has three widgets in `app/Filament/Widgets/`, all lazy loaded (each one is fetched in its own request after the page shell paints).

- `StatsOverview`: five counts, refreshed every 15 seconds (`$pollingInterval = '15s'`).
- `NumeraStatus`: a bar chart of sold and unsold plots per month. It runs 24 queries, two per month, each with a sale subquery (`whereHas` / `whereDoesntHave`).
- `NumeraChart`: a line chart of plots registered per month. It runs 12 queries with `whereMonth`.
- Both charts inherit Filament's default refresh of every 5 seconds (`vendor/filament/widgets/src/Concerns/CanPoll.php`). One open home screen tab runs about 36 queries every 5 seconds and 5 more every 15 seconds, and each staff member with the tab open adds the same load. That load slows every other screen too.

The numbers are also not honest today:

- `NumeraChart` uses `whereMonth` with no year, so each bar adds up that month across every year.
- `NumeraStatus` builds each month with `$now->copy()->month($month)`. On the 29th, 30th, or 31st, Carbon overflows short months (asking for February 31 gives March 3), so a bar can show the wrong month.
- The "sold plots" card (`ټوټال پلورل شوی نمرو`) shows `CustomerNumeraha::count()`, the number of sales. That is the same number as the `اجناس` card, and a plot with two sales counts twice. The sidebar from spec 0001 already counts sold plots correctly.

Constraints: production runs MySQL, CI runs the tests on throwaway SQLite (`verify-release.yml`), and local tests use the `.env` database. Office size is unknown. No profile from the live server exists. The cost above comes from reading the code, so the fix must be checked on the live server.

## Requirements

**User stories**:
- As a staff member, I want the home screen counts and charts to show within a couple of seconds, so I can start work.
- As a staff member, I want those numbers to match the office records, so I can trust them.

**Acceptance criteria**:
- **AC-1**: While the home screen stays open, no widget refreshes itself. New numbers appear when the page is loaded again.
- **AC-2**: Loading the home screen runs one query for each chart, no query per month, plus the four cheap counts and one cache read for the cards.
- **AC-3**: The sold and unsold chart shows, for each month of the current calendar year in `Asia/Kabul`, the plots registered that month that are not archived. They are split into plots with at least one sale and plots with none. A plot with two sales counts once. The months are right on every day of the month, including the 29th, 30th, and 31st.
- **AC-4**: The registration chart shows plots registered per month of the current calendar year only, not archived. Earlier years are not added in. For each month, its value equals sold plus unsold in AC-3.
- **AC-5**: Both charts always show 12 months, January to December, with the same labels as today. A month with no plots shows 0.
- **AC-6**: The sold plots card shows the stored `sold` number from `PlotSidebarCounts::read()`, the same number as the sidebar badge. If that pair is missing and cannot be built, the card shows `—` and the page still opens.
- **AC-7**: The customers, plots, finance, and sales cards show the same counts as today.
- **AC-8**: A guest is sent to the login page. No new permission.

## Options considered

### Option 1: Fix in place

Turn off the refresh, rewrite each chart as one query grouped by month, and point the sold card at the stored pair.

**Pros**:
- The page and server load drop at once, with no new moving parts.
- Fixes the three wrong numbers in the same change.

**Cons**:
- Each page load still counts the data (two chart queries plus four counts). On a very large office this may need an index later.
- Numbers on an open tab do not update until a reload.

### Option 2: Store all dashboard numbers, rebuilt on writes

Extend the spec 0001 pattern: save every card and chart value in the cache and rebuild it when a plot, sale, customer, or finance row changes.

**Pros**:
- A load reads stored values only.

**Cons**:
- Four models now need rebuild hooks, and any write that skips model events leaves the screen wrong. Spec 0001 already lives with this risk for two numbers.
- At a new year the charts must roll over with no write to trigger it.

### Option 3: Short lived cache (a few minutes)

Wrap each widget's numbers in `Cache::remember` for a few minutes.

**Pros**:
- About five lines of code.

**Cons**:
- A sale saved a minute ago is missing from the home screen. That breaks "stay honest".

## Decision

**Chosen option**: Option 1: Fix in place

Stop widget refreshing, make each chart one query grouped in PHP, and read the sold card from the stored sidebar pair.

## Rationale

The measured cost is repeated work (36 queries every 5 seconds), not the cost of one load. Removing the repeat and the 12 to 24 queries per load fixes the cause. Option 2 adds rebuild hooks for four models to save two queries, and Option 3 shows old numbers, which conflicts with the scope requirement that the numbers match the records. Grouping in PHP instead of SQL `MONTH()` keeps one query that works on both MySQL in production and SQLite in CI. The runner up, a raw `GROUP BY MONTH(created_at)`, is lighter on a huge table but fails the CI tests.

## Feature design

**Data model sketch**:

No schema change. Reads only:

- `numerahas.created_at`: the month a plot was registered. Laravel stores it in the app timezone (`Asia/Kabul`).
- `numerahas.archived_at`: archived plots are hidden by the archive scope. Always start from `Numeraha::query()` so the scope stays on.
- `customer_numerahas.numeraha_id`: a plot is sold when one row points at it (the `customers` relation). This column is already indexed by its foreign key.
- Cache entry `sidebar.plot_counts` from spec 0001, read through `PlotSidebarCounts::read()`.

**API surface**:

No new route. The surfaces are the three widgets on `/admin`.

| Surface | Query | Output | Auth | Errors |
|---|---|---|---|---|
| `NumeraStatus` (bar) | One query: plots of this year with `created_at` and a sale flag (`withExists('customers')`), selecting only `id` and `created_at` | Two series of 12 integers, sold and unsold | Signed in panel | A query error shows Filament's widget error. The rest of the page opens. |
| `NumeraChart` (line) | One query: `created_at` of plots of this year | One series of 12 integers | Signed in panel | Same |
| `StatsOverview` (cards) | `Customers::count()`, `Numeraha::count()`, `Finance::count()`, `CustomerNumeraha::count()`, `PlotSidebarCounts::read()` | Five card values | Signed in panel | Sold pair missing: `—` |

**Value sourcing**:

| Action | Value | Source |
|---|---|---|
| Chart year range | Start and end of this year | `now()->startOfYear()` and `now()->endOfYear()` in the app timezone. `whereBetween('created_at', …)` |
| Chart bucket | Month 1 to 12 | `created_at->month` of each row, grouped in PHP. Never `$now->month($m)` |
| Chart labels | `Jan` … `Dec` | `Carbon::create(null, $m, 1)->format('M')`, day 1 so no overflow |
| Sold per month | Integer | Rows in that month whose sale flag is true |
| Unsold per month | Integer | Rows in that month whose sale flag is false |
| Registered per month | Integer | All rows in that month (equals sold plus unsold) |
| Empty month | 0 | The 12 buckets start at 0 before the rows are counted |
| Sold plots card | Integer or `—` | `PlotSidebarCounts::read()['sold']`, or `—` when `read()` returns null |
| Other cards | Integers | The same `count()` calls as today |

**Key invariants**:

- No widget sets a refresh interval (`protected static ?string $pollingInterval = null;` on all three).
- Each chart runs exactly one database query per load.
- Every plot query starts from `Numeraha::query()` (archive scope on).
- A plot is in exactly one of sold or unsold.
- No raw SQL date functions, so the same code runs on MySQL and SQLite.
- The sold card never counts plots itself; it only reads the stored pair.

**Security model**:

Unchanged. Signed in staff see the dashboard. A guest goes to `/admin/login`. The widgets show counts only.

**Configuration required**:

None.

**Critical test scenarios**:

- Buckets: create plots this year in two months (one sold, one with two sales, one unsold), one plot last year, and one archived plot. The bar chart shows the right sold and unsold per month, the line chart matches their sum, last year and the archived plot are left out, and the other months show 0. Verifies **AC-3**, **AC-4**, **AC-5**.
- One query each: with the query log on, each chart's `getData()` runs one query. Verifies **AC-2**.
- Month end: with the clock set to the 31st, every month lands in its own bucket. Verifies **AC-3**.
- Sold card: with a stored pair, the card shows its `sold`. With `read()` returning null, it shows `—`. Verifies **AC-6**.
- By hand on the live server: open `/admin`, watch the network tab for a minute (no repeat requests), and the counts and charts show within a couple of seconds. Verifies **AC-1**, **AC-7**, **AC-8**.

## Build plan

No migration. For this feature, Skateboard means one shippable whole: faster and honest ship together, because a fast chart with wrong months is not a win.

1. Set `protected static ?string $pollingInterval = null;` on `StatsOverview`, `NumeraStatus`, and `NumeraChart`. Satisfies **AC-1**.
2. Rewrite `NumeraStatus::getData()`: one query for this year's plots with the sale flag, then fill 12 buckets in PHP. Keep the dataset labels, colors, and type. Satisfies **AC-2**, **AC-3**, **AC-5**.
3. Rewrite `NumeraChart::getData()` the same way with one series, and remove `getNumerahasPerMonth()`, which it replaces. Satisfies **AC-2**, **AC-4**, **AC-5**.
4. Point the sold plots card in `StatsOverview` at `PlotSidebarCounts::read()`, showing `—` when it returns null. Leave the other cards and the existing sparklines alone. Satisfies **AC-6**, **AC-7**.
5. Add one feature test, `tests/Feature/DashboardWidgetsTest.php`, using `DatabaseTransactions` so the rows roll back on the `.env` database. Cover the bucket, query count, and month end scenarios above. Satisfies **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**.
6. Check by hand on the live server as in the last test scenario. Satisfies **AC-1**, **AC-7**, **AC-8**.

## Consequences

**Positive**:
- An open home screen tab stops loading the database every 5 seconds, which also helps every other screen.
- One load drops from about 41 queries to about 7.
- Three wrong numbers become right.

**Negative / tradeoffs**:
- An open tab shows the numbers from when it was loaded. Staff reload to see new ones.
- The registration chart now shows this year only. Staff used to the old bars (all years added together) will see smaller numbers. The new numbers are the honest ones.
- The sold card now shows sold plots, not sales. It will be lower than before when a plot has more than one sale.
- The bar chart loads one row per plot registered this year into PHP. Fine for an office of this size. If a single year reaches tens of thousands of plots, switch to SQL grouping with an index on `created_at`.

**Neutral**:
- Rollback is reverting the commit. Nothing is stored.
- The sold card inherits spec 0001's behavior: a write that skips model events leaves it one change behind until the next rebuild.

## Follow-up

- [ ] After it ships, time `/admin` on the live server. If it is still slow, profile the four card counts and consider an index on `numerahas.created_at`.
- [ ] The card sparklines (`->chart([...])`) are made up numbers. Decide whether to remove them or feed them real data. Out of scope here.
- [ ] Confirm with staff that "this calendar year" is the right window for both charts, versus the last 12 months.

# 0001. Store the sidebar plot counts

**Date**: 2026-12-01
**Status**: In Progress

## Summary

The sold and unsold numbers in the sidebar will be saved in the cache the app already uses, instead of counted again on every screen. They are rebuilt when a plot or a sale changes, and once when a file import stops. A normal move between screens only reads those two stored numbers. The first page after the cache is empty builds them once. This needs no new table on the live server.

## Context

> ⚠️ Premise note: No click on the live server was timed. The two sidebar counts are real work on every screen, and that is the work you asked to remove. If the wait you feel is the destination list, the home charts, or the server itself, this change will not make moving feel fast. Ship this, then try one move. The home screen and the daily lists are the next features if it is still slow.

Staff move between screens in the signed in back office. On every screen, the sidebar counts how many plots are sold and how many are not. Each count asks the database before the page is shown. The office size is unknown, so the target is the live server as it is today: a daily screen within a couple of seconds.

This decision covers only those two numbers. The home charts, the rows inside a list, opening or saving the rest of a form, printed documents, and making import itself faster are other features.

A push to main runs migrations on the live server. A schema change is a production change. The two numbers must keep the meaning they have today. Archived plots stay out of both. A plot with more than one sale counts once. A missing number must not stop the page. Leaving this undecided means every click keeps paying for both counts.

## Requirements

**User stories**:
- As a staff member, I want to move between screens without waiting for the plot counts, so the panel feels quick.
- As a staff member, I want the sold and unsold numbers to change when the plots or sales change, so the sidebar stays honest.

**Acceptance criteria**:
- **AC-1**: On a normal move from one signed in screen to another, the sidebar reads the stored sold and unsold numbers and does not run the two plot count queries.
- **AC-2**: The sold number is how many plots are not archived and have at least one sale. The unsold number is how many plots are not archived and have no sale. A plot with two sales counts as one sold plot.
- **AC-3**: Registering a plot, archiving it, restoring it, saving a sale (including pointing that sale at another plot, and saving it from the income screen), or deleting a sale rebuilds both numbers before that screen answers.
- **AC-4**: A file import rebuilds both numbers once when it stops, including when it stops part way, and does not rebuild on every row.
- **AC-5**: When the stored pair is missing, the page that notices builds both numbers once and shows them. That page may be slow. Later moves read the stored pair.
- **AC-6**: A true zero shows as 0. If the numbers cannot be built and no older pair exists, both links still show, with no number, and the page still opens. A failed rebuild does not erase an older pair.
- **AC-7**: A guest does not see the sidebar. A signed in staff member sees both numbers. There is no new permission.

## Options considered

### Option 1: The cache the app already has

Store the two numbers in the existing cache. Rebuild them when the data changes, and when the pair is missing. No new table.

**Pros**:
- No migration on the live server.
- A normal page reads two numbers instead of counting plots.

**Cons**:
- Clearing the cache forgets the numbers. The next page builds them once and can be slow.
- The pair can be missing, so the screen needs a rule for that.

### Option 2: The settings store used for the footer

Store the two numbers beside the other office settings.

**Pros**:
- The numbers survive a cache clear.
- The project already has a settings pattern.

**Cons**:
- Needs a settings migration on the live server.
- Settings are a poor home for numbers that change on every sale.

### Option 3: A new one row record

Add a table that holds only the sold count and the unsold count.

**Pros**:
- The numbers survive a cache clear.
- The record is obvious to find.

**Cons**:
- A new table and a migration, for two integers, on the live server.
- More structure than the problem needs.

### Option 4: A sold or free flag on each plot

Store the answer on the plot, and add the flags up for the sidebar.

**Pros**:
- Later list screens could share the same flag.

**Cons**:
- Changes the plot table and needs a backfill of live plots.
- The flag can drift from the real sales. That is a larger change than this feature.

## Decision

**Chosen option**: Option 1: The cache the app already has

Store one pair of integers in the existing cache. The sidebar reads that pair. Writes rebuild the pair after the data is saved, before the screen answers.

## Rationale

You asked for a faster move between screens, with the two counts still honest, and with no new table. The cache is already on the database store, and the lock table for it already exists. A settings row or a counter table would survive a cache clear, and that is the best argument for them. It is not worth a live migration for two integers that can be rebuilt from the plots.

A flag on each plot looks helpful for later, and it is the wrong size here. It touches live plot rows, and it can disagree with the sales. The home screen and the lists are separate features. This spec does not try to speed them up.

The pair is rebuilt from the plots, not by adding and subtracting. Adding and subtracting drifts. A full recount on a save is cheap next to counting on every click, and it stays true when one sale is deleted but another sale remains. The office size is unknown. If a save becomes slow because the recount is heavy, that is a later decision, not this one.

## Feature design

**Data model sketch**:

No new table. One cache entry in the store the app already uses (the database cache).

| Entry | Fields | May be missing |
|---|---|---|
| `sidebar.plot_counts` | `sold` whole number, `unsold` whole number | Yes, the whole entry |

No primary key and no foreign key. Both fields are written together, in one cache write. The entry does not expire. It stays until a successful rebuild replaces it. A plot is not linked to the entry.

Derived each time the pair is rebuilt, using `Numeraha::query()` so the archive scope stays on:

- `sold`: plots that have at least one related sale (`whereHas('customers')`). The relation method on the model is `Customers`. Keep calling `customers`, which is what the sidebar calls today.
- `unsold`: plots with no related sale (`whereDoesntHave('customers')`).
- Archived plots (`archived_at` set) are in neither number, because the archive scope hides them. Do not remove that scope.

**State transitions**:

- Missing: the entry is absent, or it does not hold both whole numbers.
- Present: both whole numbers are stored, including 0.
- Replaced: a successful rebuild writes a new pair over the old one.
- A failed rebuild leaves the previous pair in place. If there was no previous pair, the state stays missing. The old pair stays until a later rebuild succeeds. There is no timer that retries it.

**API surface**:

No new address and no new public route. The surface is the two sidebar links that already exist.

| Surface | When | Inputs | Outputs | Auth | Errors |
|---|---|---|---|---|---|
| Sold link badge | Every signed in page | None. Read the cache entry. | The `sold` integer, including 0, or no badge | Signed in panel | Rebuild failed and no older pair: no badge. The page still opens. |
| Unsold link badge | Every signed in page | None. Read the same entry. | The `unsold` integer, including 0, or no badge | Signed in panel | Same as the sold badge. |
| Rebuild | After the plot or sale transaction commits, when one import call stops, or when a page finds the pair missing | Committed plots and sales, read inside one database transaction | Both integers stored together, or nothing written | The write was already allowed | A count error, a lock miss, or a cache write error writes nothing and does not throw. The save and the import still stand. The old pair stays. |

A failed rebuild stays on the stored pair, or on no badge. Counting plots again on every page would bring the wait back.

**Value sourcing**:

| Action | Value produced or displayed | Source |
|---|---|---|
| Show the sold badge | Sold count | `sidebar.plot_counts.sold`. If the entry is missing, one rebuild for that page sets it from plots that are not archived and have a sale. Both counts are read inside one database transaction. |
| Show the unsold badge | Unsold count | `sidebar.plot_counts.unsold`, from that same transaction, for plots that are not archived and have no sale. |
| Show 0 | The integer 0 | The rebuilt count when that group is empty. 0 is stored. It is not a missing entry. |
| Show no number | No badge | The entry is missing and the rebuild on that request failed. |
| A normal move stays light | No plot count query | The badge reads the cache entry and does not query plots while the pair is present. |
| A plot counts once | Sold or unsold, never both | `whereHas('customers')` and `whereDoesntHave('customers')` on `Numeraha::query()`. |

**Key invariants**:

- Both numbers are written together, or the old pair stays.
- A normal page with a present pair does not run the two count queries.
- Archived plots are in neither number.
- A plot with many sales is one sold plot.
- A failed rebuild never rolls back the plot, the sale, or the import.
- There is no new permission and no new route.
- The entry does not expire.
- Both counts in one rebuild come from one database transaction.
- A rebuild that was only filling a missing entry, and that finds a pair already stored once it holds the lock, does not count again.
- A rebuild that follows a plot or sale change always counts, even if a pair is already stored.
- If the lock is not acquired within 5 seconds, nothing is written.
- The page shows only a pair that is stored. A count that was computed and not stored is not shown.
- Listeners run after the database commit. With no open transaction, they run at once.
- Import pauses the rebuild around the row loop, then rebuilds once. It does not turn off other model events.

**Security model**:

Anyone who can open the panel sees both numbers, as they do today. A guest is sent to the login page and does not see the sidebar. The numbers are counts only. They are not customer names, phones, or prices. No new role. This feature does not widen access to payment or customer records.

**Configuration required**:

None. Use the cache store the app already uses. Do not add an env var. The `cache` and `cache_locks` tables are already migrated.

**Critical test scenarios**:

- Happy path: move from one signed in screen to another. Both badges show the stored numbers, and the two count queries do not run. Verifies **AC-1**, **AC-2**, **AC-7**.
- Save path: save a sale, including one pointed at a different plot. Before the screen answers, both numbers match the plots. Verifies **AC-3**.
- Import path: import stops part way. The pair was rebuilt once, not on every row, and it includes the rows already saved. Verifies **AC-4**.
- Empty cache: the first page builds the pair. The next move only reads it. Verifies **AC-5**.
- Failure: a count error, a missed lock, or a cache write error keeps the old pair and does not throw. With no old pair, both links show and neither has a number, and the page opens. A real zero shows as 0. Verifies **AC-6**.

## Build plan

No migration. Skateboard for this feature means one usable whole: the badges are fast and still honest. Ship the read and the rebuild together. A fast number that ignores a new sale is not that whole.

1. [x] Add `App\Support\PlotSidebarCounts` with one read and one rebuild. Store `sidebar.plot_counts` with no expiry. The read memoizes the result for the rest of the request, so both badges share it and a failed fill is tried once per page. The rebuild waits up to 5 seconds for the cache lock named `sidebar.plot_counts`. If the lock is not acquired, write nothing and return failure. After the lock is acquired, a fill of a missing entry reads the cache again and returns that pair when another request already stored it. A rebuild after a real change always counts. Both counts run inside one database transaction, then one cache write stores them together. On a count error, a lock miss, or a cache write error, write nothing, do not throw, and do not show an unstored count. Satisfies **AC-2**, **AC-5**, **AC-6**.
2. [x] Point both sidebar badges in `app/Providers/Filament/AdminPanelProvider.php` at the read. Return the integer, including 0. Return no badge only when the pair is still missing after a failed rebuild. Do not query plots when the pair is present. Satisfies **AC-1**, **AC-5**, **AC-6**, **AC-7**.
3. [x] After a plot create, archive, or restore, and after a sale save or delete, call the rebuild before the screen answers, and only after the database commit. Register the listeners in `AppServiceProvider` and run them through `DB::afterCommit`, which runs at once when no transaction is open. On `Numeraha`, use one `saved` listener: rebuild when the row was just created, or when `archived_at` changed. On `CustomerNumeraha`, rebuild on save and on delete, which covers sales and the income screen. Skip the rebuild while the import pause is on. Do not use `NumerahObserver`. It is not registered, and it is for notices. Satisfies **AC-3**.
4. [x] Treat one call of `MyNumerahaImport::collection` as one import stop. This importer receives the sheet in that one call. Inside the call, create the rows inside `PlotSidebarCounts::withoutRefresh`, which only pauses the recount and ends when the closure exits, including on an exception. Other model events still run. In a `finally` block, rebuild once, so a partial stop still refreshes. Satisfies **AC-4**.
5. Check by hand: a normal move does not count plots, a sale save updates both numbers, a true zero shows as 0, and a missing pair does not stop the page. Satisfies **AC-1**, **AC-3**, **AC-6**.

## Consequences

**Positive**:
- A normal move reads two stored numbers.
- The meaning of sold and unsold stays the one the sidebar uses today.
- The live server gets no new table.

**Negative / tradeoffs**:
- The page after a cache clear, and the first page ever, can be slow.
- Saving a plot or a sale waits on the recount. Editing a payment on a sale recounts too, because that save is a sale save.
- Two people saving at once wait on one lock for up to 5 seconds. If the lock is not acquired, that save writes nothing to the cache. The pair can stay one change behind until the next successful rebuild.
- If the live wait is the home screen or the lists, staff will not feel this change.

**Neutral**:
- No new env var.
- Rollback is reverting the code. A leftover cache entry is harmless.
- A writer that skips model events leaves the pair old until the next successful rebuild. That includes a direct database edit, a bulk write that does not fire events, and a quiet save. This spec does not add a database trigger for those paths.

## Follow-up

- [ ] After this is in, try one move on the live server. If it is still slow, the next feature is the home screen, then the daily lists. This spec does not change those.
- [ ] If a save becomes slow because the recount is heavy, the office is large enough to revisit. Do not add a flag on each plot unless that shows up.

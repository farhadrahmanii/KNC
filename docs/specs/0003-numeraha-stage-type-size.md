# 0003. Plot counts and details by stage, type, and size

**Date**: 2026-12-13
**Status**: In Progress

## Summary

Staff answer buyers with "how many unsold plots of this stage, type, and size are left". This spec adds a stage and a plot type to every plot, and puts a row of count cards (small number boxes) above the existing plot list at `/admin/numerahas`. The cards follow the list filters, so the numbers and the rows always match. There is no new page and no new sidebar entry. The schema change is additive and nullable, so it is safe on live data.

## Context

A plot today has a size (`numera_type`, for example 10 بسوه ای) and an area (`Land_Area`), but no project stage and no plot type. Staff cannot say how many HD plots in stage 1 are still unsold without counting rows by hand. The only counts are the sold and unsold sidebar badges (spec 0001) and the dashboard cards, and neither one can be narrowed.

Forces:
- One screen already holds the plot details, the sold filter, the archive filter, the search, and the record actions. The sold and unsold sidebar links are filter URLs on that list.
- Stages are open ended. Staff add them as the project grows.
- Money lives on sale rows (`customer_numerahas.total_price`, `payed_price`), stored as text. A plot can have more than one sale row. `Land_Area` is also stored as text.
- A push to `main` migrates production. Old plots have no stage or type, and the Excel import does not send those fields.
- The office size is unknown. The counts run on every filter change, so they must stay to a handful of grouped queries.

## Requirements

**User stories**:
- As a staff member, I want to pick a stage, a type, and a size and see at once how many plots are sold and unsold, so I can answer a buyer without counting.
- As a staff member, I want the counts and the plot rows on one screen, so I can open a matching plot straight away.
- As a staff member, I want to give older plots a stage and type when I learn them, without being blocked by missing data.

**Acceptance criteria**:
- **AC-1**: The plot list shows a totals row above the table: plot count, sold, unsold, total land area, total price, paid, and due. Every number covers exactly the plots the table currently matches (all filters, archive state, and search).
- **AC-2**: Below the totals, with no stage selected, one card per registered stage appears in stage number order, each showing total, sold, and unsold. Stages with zero plots show 0. A **بې پړاوه** card appears at the end only while plots without a stage match.
- **AC-3**: Stage card counts use the current size, sold, archive, and search, and ignore the stage and type selections.
- **AC-4**: Clicking a stage card selects that stage in the filter, resets type to All, keeps size, and returns to page one. Rows and all cards update together.
- **AC-5**: With a stage selected, the second row shows a **ټول پړاوونه** card first (clicking it clears the stage), then all eight types with total, sold, and unsold inside that stage, including zeros, then **بې ډوله** while untyped plots match. Type counts ignore the type selection. Clicking a type card selects that type.
- **AC-6**: Each size option in the size filter shows its count, for example `10 بسوه ای (12)`, within the current stage, type, sold, archive, and search, ignoring the size selection itself.
- **AC-7**: Money totals add up every sale row of the matching plots. Due is total price minus paid, summed as is, so an overpayment lowers it. Money shows as AFN, formatted like the income screen.
- **AC-8**: Above the table there are a searchable stage select (default **ټول پړاوونه**), a type select, and a size select, each with an explicit Unassigned choice. Changing stage resets type and keeps size. Changing any filter starts at page one. Filters and page survive opening a record and pressing back.
- **AC-9**: The table shows plot code, stage, type, and size together. Search, the sold filter, the archive controls, the sold and unsold sidebar links, and the existing record actions keep working.
- **AC-10**: The create form requires stage, type, and size, grouped together. Editing an older plot with no stage or type saves without them. The Excel import keeps working when the file has no stage or type columns.
- **AC-11**: Staff can add a stage from the plot form with a unique stage number. It shows at once in the form and as a 0 card on the list. A duplicate number is refused with a Pashto message.
- **AC-12**: When no plot matches, the totals show 0, and the empty table offers a clear filters action.
- **AC-13**: The cards wrap into a grid (4 per line on desktop, 2 on mobile) in RTL, and work on mobile.

## Options considered

### Option 1: Count cards on the existing plot list
A header widget on `ListNumerahas` reads the table's active filters and search. Totals on top, stage or type cards below, size counts inside the size select.

**Pros**:
- Counts and rows can never disagree. The details are one click away.
- No new route, sidebar entry, or screen to keep in step. The sold and unsold links keep working.

**Cons**:
- The list page does more queries on every filter change.
- A long stage list pushes the table down the page.

### Option 2: A separate summary page
A new Filament page with one card per stage and type. A click opens the plot list filtered.

**Pros**:
- A clean overview for managers. The plot list stays as it is.

**Cons**:
- The filters live in two places and drift apart.
- Staff move between two screens to answer one buyer.

### Option 3: One sidebar entry per stage, with a count badge

**Pros**:
- Visible from every screen.

**Cons**:
- Stages are open ended, so the sidebar keeps growing. Badges run on every page, which spec 0001 worked to avoid.
- Shows one number only, no type or size breakdown.

## Decision

**Chosen option**: Option 1: Count cards on the existing plot list.

Add `stages`, `numerahas.stage_id`, and `numerahas.plot_type`. Then put a filter aware header widget on `/admin/numerahas` with a totals row and a stage or type card row, and add counts to the size filter options.

## Rationale

The core job is answering a buyer with a filtered count, and the next step is opening one of those plots. Only Option 1 keeps the number and the rows on the same filters, so they cannot disagree. Option 2 would be the pick if management reporting were the main job, but you chose availability. Option 3 cannot scale with open ended stages, and it brings back the per page counting that spec 0001 removed.

The breakdown counts cannot simply reuse the table query, because stage cards must ignore the stage and type filters. So each filter's condition lives once, as a scope (a reusable query condition) on `Numeraha`, and both the table filters and the widget call it. A test pins the widget totals to the table's own record count, so the two cannot drift.

Recommended calls made here:
- **Clicks reach the table through a Livewire event** (a message from the widget to the page) handled on `ListNumerahas`. The runner up, links with the filter in the URL, reloads the page and drops the other filters.
- **No cache.** These are a handful of grouped queries on the indexed `stage_id` and on `numera_type`. The 0001 cache stays for the sidebar only. Add one only if the live list is measured slow.
- **Money uses `CAST(... AS DECIMAL)`** in SQL on the text columns, which matches your answer that values are plain digits. The runner up, cleaning the values in PHP, loads every sale row.

## Feature design

**Data model sketch**:

| Table | Column | Type | Null | Notes |
|---|---|---|---|---|
| `stages` (new) | `id` | bigint PK | no | |
| | `number` | unsigned smallint | no | unique. Display is `پړاو {number}` |
| | `created_at`, `updated_at` | timestamps | yes | |
| `numerahas` (add) | `stage_id` | bigint FK → `stages.id` | yes | index. `restrictOnDelete`: stages are never deleted |
| | `plot_type` | string(191) | yes | index. One of the 8 codes below |

Relationships: `Stage` 1:N `Numeraha` (`Numeraha::stage()` belongs to, `Stage::numerahas()` has many). Existing: `Numeraha` 1:N `CustomerNumeraha` (`sales`).

Plot types are one constant list, for example `Numeraha::PLOT_TYPES`, with the code stored and `code · label` shown:

| Code | Label |
|---|---|
| HD | لوړ تراکم |
| MD | منځنی تراکم |
| LD | ټیټ تراکم |
| MUR | ګډ استوګنځی |
| CC | مرکزي سوداګریز |
| SCH | ښوونځي |
| HC | کلینیکونه او روغتونونه |
| LC | محلي سوداګریز |

Size stays in `numera_type` with the existing option list. The form label becomes **د نمرې اندازه**, stage is **پړاو**, type is **د نمرې ډول**. `Land_Area` is unchanged.

**API surface** (Filament surfaces, no new routes):

| Surface | Where | Inputs | Outputs | Auth | Errors |
|---|---|---|---|---|---|
| Plot list filters | `NumerahaResource::table()` | `stage` (id or `none`), `plot_type` (code or `none`), `size` (`numera_type` value or `none`), existing `archived`, existing sold ternary (keep its Pashto key, the sidebar URLs use it), search | Filtered rows | Panel login | Unknown id or code matches nothing |
| `PlotCounts` header widget | `ListNumerahas::getHeaderWidgets()`, page uses `ExposesTableToWidgets`, widget uses `InteractsWithPageTable` | `tableFilters`, `tableSearch` (reactive) | Totals row, stage row or type row | Panel login | A count error shows `—` on the cards and leaves the table working |
| Card click | Widget dispatches `plot-list-filter` with `stage` or `plot_type`; `ListNumerahas` handles it with `#[On]` | stage id, `none`, `null` (all), or type code | Filter set, type reset on a stage change, `resetPage()` | Panel login | |
| Size option counts | Size `SelectFilter` options closure, injects `$livewire` to read filters and search | current filters except size | `label (n)` | Panel login | |
| Add stage | `createOptionForm` on the stage select in the plot form | `number` (required, integer ≥ 1, unique) | New stage, selected | Panel login | Duplicate: Pashto validation message |

**Value sourcing**:

| Action | Value | Source |
|---|---|---|
| Totals row | plot count, sold, unsold | `getPageTableQuery()` (the table's exact query), then `whereHas('sales')` / `whereDoesntHave('sales')` |
| Totals row | land area | `SUM(CAST(Land_Area AS DECIMAL(14,2)))` over the same query |
| Totals row | total price, paid | `SUM(CAST(total_price AS DECIMAL(15,2)))`, `SUM(CAST(payed_price AS DECIMAL(15,2)))` on `customer_numerahas` where `numeraha_id` is in the table query ids |
| Totals row | due | total price minus paid, derived |
| Stage cards | per stage total, sold, unsold | Plot list query helper with all filters and search except `stage` and `plot_type`, grouped by `stage_id`, sold via a `sales` exists subquery. Left joined onto all `stages` so zeros show |
| Stage card order and label | `پړاو {number}` | `stages.number` ascending |
| بې پړاوه card | count, visible when above 0 | The `stage_id IS NULL` group of the same query |
| Type cards | per type total, sold, unsold | The same helper except `plot_type`, grouped by `plot_type`, filled with 0 for the 8 codes; `NULL` group → بې ډوله |
| Size option counts | `(n)` per size | The same helper except `size`, grouped by `numera_type` |
| Archive scope in the counts | which plots count | The `archived` filter state from `tableFilters` (the list query removes `ArchivableScope`) |
| Search in the counts | matching plots | A `Numeraha` search scope over exactly the table's searchable columns (`numera_id`, `numera_type`, `Land_Area`, `description`) |
| Money format | AFN | Same as `NumerahaIncomeResource` (`money('AFN', locale: 'en')` style) |

**Key invariants**:
- Each filter condition (stage, type, size, sold, archived, search) is defined once, as a `Numeraha` scope. The table filter `->query()` and the widget both call it.
- Totals equal the table's own record count for the same filters and search.
- The sold and unsold meaning is `whereHas` / `whereDoesntHave` on sales, as in spec 0001.
- One count pass is at most 5 queries: totals, money, stages, types or nothing, sizes.
- Columns stay nullable. "Required" is a create form rule only.
- The sold filter's name and the sidebar link URLs are unchanged.

**Security model**: Any signed in staff member sees all cards, including money, as they do on the income screen today. Guests go to `/admin/login`. No new role.

**Configuration required**: none.

**Critical test scenarios**:
- Stage 1, HD, 10 بسوه ای: every row matches all three. A stage 1 MD plot of the same size is excluded. The totals equal the row count. Verifies **AC-1**, **AC-8**
- With the unsold filter on, the stage cards count only unsold plots. Verifies **AC-3**, **AC-9**
- Click the stage 2 card while HD and a size are selected: type resets, size stays, page one, cards switch to types. Verifies **AC-4**, **AC-5**
- A plot with two sales of 100 and 50 total, 80 and 70 paid: price 150, paid 150, due 0. Verifies **AC-7**
- A totals query with a search term equals the table's record count (pins the helper to the table). Verifies **AC-1**, **AC-3**
- Edit an older plot with no stage: it saves. Import a file without the new columns: rows save with null stage and type. Verifies **AC-10**
- Add stage 3 from the form: a 0 card appears. Adding 3 again is refused. Verifies **AC-11**
- Filters that match nothing: all zeros, and a clear filters action. Verifies **AC-12**

## Build plan

Skateboard: the first slice already answers "how many unsold are left".

1. Additive migration: create `stages`, then add nullable `stage_id` (FK, index) and `plot_type` (index) to `numerahas`, guarded by `Schema::hasTable` and `Schema::hasColumn`. Add a `Stage` model, `Numeraha::stage()`, `PLOT_TYPES`, and `$fillable`. Satisfies **AC-10**, **AC-11**
2. Plot form: put پړاو (searchable, with `createOptionForm` for a unique number), د نمرې ډول, and د نمرې اندازه together. Require them on create only. Satisfies **AC-10**, **AC-11**
3. Table: add stage and type columns beside code and size. Add the stage, type, and size `SelectFilter`s above the content, each with Unassigned, all calling the new `Numeraha` scopes. Move the sold and archive conditions onto scopes without renaming those filters. Reset type when stage changes. Satisfies **AC-8**, **AC-9**
4. `PlotCounts` widget, totals row only, on `ListNumerahas` through `ExposesTableToWidgets`. Satisfies **AC-1**, **AC-7**, **AC-12**
5. Stage card row and type card row, with the بې پړاوه and بې ډوله cards, the card click event, and the RTL wrap grid. Satisfies **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-13**
6. Size option counts in the size filter. Satisfies **AC-6**
7. Empty state clear filters action, and confirm filters and page survive back navigation (the list keeps them in the URL). Satisfies **AC-8**, **AC-12**
8. Feature tests for the scenarios above. The `.env` database is used, so create and clean up your own rows; no `RefreshDatabase`. Satisfies **AC-1**, **AC-3**, **AC-7**, **AC-10**

## Consequences

**Positive**:
- Staff answer an availability question from one screen, and the matching plots are right there.
- Stage and type become real, filterable data, and old plots keep working.

**Negative / tradeoffs**:
- The plot list runs up to 5 extra grouped queries on every filter change. The money query scans the sales of all matching plots.
- Text stored prices and areas that are not plain numbers count as 0 without any warning (accepted: you said they are plain digits).
- Many stages push the table lower on the page.
- Every signed in staff member sees money totals on the plot list.

**Neutral**:
- Migration is additive and nullable, safe on live data. Rollback means reverting the code. The extra columns can stay.
- No PDF, Word, or Blade template changes. No `npm run build` unless the card grid needs Tailwind classes that are not built yet.
- The import ignores stage and type.

## Follow-up

- [ ] Decide whether printed sale documents (PDF and `.docx`) should show stage and type.
- [ ] Decide whether `MyNumerahaImport` should read optional stage and type columns.
- [ ] If the live plot list feels slow after this, measure the count queries before adding any cache.
- [ ] If management later needs a printable or Excel report of these counts, that is a separate summary page (Option 2).

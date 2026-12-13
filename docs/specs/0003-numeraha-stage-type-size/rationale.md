# 0003. Rationale: plot counts and details by stage, type, and size

The decision record behind [index.md](index.md).

## Context

A plot today has a size (`numera_type`, for example 10 بسوه ای) and an area (`Land_Area`), but no project stage and no plot type. Staff cannot say how many HD plots in stage 1 are still unsold without counting rows by hand. The only counts are the sold and unsold sidebar badges (spec 0001) and the dashboard cards, and neither one can be narrowed.

Forces:
- One screen already holds the plot details, the sold filter, the archive filter, the search, and the record actions. The sold and unsold sidebar links are filter URLs on that list.
- Stages are open ended. Staff add them as the project grows.
- Money lives on sale rows (`customer_numerahas.total_price`, `payed_price`), stored as text. A plot can have more than one sale row. `Land_Area` is also stored as text.
- A push to `main` migrates production. Old plots have no stage or type, and the Excel import does not send those fields.
- The office size is unknown. The counts run on every filter change, so they must stay to a handful of grouped queries.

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

## Rationale

The core job is answering a buyer with a filtered count, and the next step is opening one of those plots. Only Option 1 keeps the number and the rows on the same filters, so they cannot disagree. Option 2 would be the pick if management reporting were the main job, but you chose availability. Option 3 cannot scale with open ended stages, and it brings back the per page counting that spec 0001 removed.

The breakdown counts cannot simply reuse the table query, because stage cards must ignore the stage and type filters. So each filter's condition lives once, as a scope (a reusable query condition) on `Numeraha`, and both the table filters and the widget call it. A test pins the widget totals to the table's own record count, so the two cannot drift.

Recommended calls made here:
- **Clicks reach the table through a Livewire event** (a message from the widget to the page) handled on `ListNumerahas`. The runner up, links with the filter in the URL, reloads the page and drops the other filters.
- **No cache.** These are a handful of grouped queries on the indexed `stage_id` and on `numera_type`. The 0001 cache stays for the sidebar only. Add one only if the live list is measured slow.
- **Money uses `CAST(... AS DECIMAL)`** in SQL on the text columns, which matches your answer that values are plain digits. The runner up, cleaning the values in PHP, loads every sale row.

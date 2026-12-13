# Verify: Plot counts by stage, type, and size · spec 0003 · updated 2026-12-13
_Steps derived from spec 0003 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual
Sign in, then open `/admin/numerahas`.

- [ ] With no filters, read the totals row → plot count, sold, unsold, land area, total price, paid, and due are shown; the plot count equals the table's record total → AC-1
- [ ] Search a plot code, turn on the archive filter, then the sold filter → the totals change with every step and still equal the table's record total → AC-1
- [ ] With no stage selected → one card per stage in stage number order, empty stages show 0, and **بې پړاوه** shows only while plots without a stage match → AC-2
- [ ] Pick a type, then a size → the stage cards follow the size but not the type; switch the sold filter to unsold → the stage cards count only unsold plots → AC-3
- [ ] Pick a type and a size, then click a stage card → that stage is selected, type resets to All, size stays, the list is on page 1, and the rows and cards update together → AC-4
- [ ] With a stage selected → **ټول پړاوونه** comes first (a click clears the stage), then all 8 types with zeros, then **بې ډوله** while untyped plots match; the type counts ignore the type choice; clicking a type card selects that type → AC-5
- [ ] Open the size filter → each option shows a count, like `10 بسوه ای (12)`, that follows stage, type, sold, archive, and search but not the size choice → AC-6
- [ ] Find a plot with two sales and check its money against the sales list → total price and paid add up every sale row, due is price minus paid (an overpayment lowers it), shown in AFN like the income screen → AC-7
- [ ] Change the stage → type resets and size stays; go to page 2, open a record, then press back → the filters and the page are kept → AC-8
- [ ] Use the sidebar sold and unsold links, archive and unarchive a plot, and use the record actions → all still work; the table shows code, stage, type, and size → AC-9
- [ ] Create a plot without stage or type → the form refuses it; edit an older plot with no stage → it saves; import an Excel file without the new columns → its rows save → AC-10
- [ ] Add a new stage from the plot form → it is selected at once and shows as a 0 card on the list; add the same number again → refused with «دا پړاو مخکې ثبت شوی دی.» → AC-11
- [ ] Search for text no plot has → every total shows 0 and the empty table offers **فلترونه پاک کړی**, which clears filters and search → AC-12
- [ ] Narrow the window to phone width, then widen it → 2 cards per line on mobile and 4 on desktop, laid out right to left → AC-13

## Value sourcing
- [ ] Totals plot, sold, and unsold equal the table's record count with the same filters and search; sold uses the same rule as the sidebar (the plot has a customer) → AC-1
- [ ] Land area is the sum of `Land_Area` over exactly the listed plots, including decimals (e.g. 100 + 50.5 = 150.5 m²) → AC-1
- [ ] Total price and paid sum `total_price` and `payed_price` from `customer_numerahas` for the listed plots only; due is derived, not stored → AC-7
- [ ] Stage cards are grouped by `stage_id` with stage and type ignored, ordered by `stages.number`, labelled `پړاو {number}` → AC-2, AC-3
- [ ] Type cards are grouped by `plot_type` within the stage, filled with 0 for all 8 codes; the `NULL` group is بې ډوله → AC-5
- [ ] Size option counts are grouped by `numera_type` with the size choice ignored → AC-6
- [ ] Archived plots count only when the archive filter includes them → AC-1, AC-3
- [ ] Search in the counts matches the table's own search (code, size, area, description) → AC-1, AC-3

## Commands
- [ ] `php artisan test --filter=PlotCountsTest` → 9 tests pass → AC-1, AC-3, AC-4, AC-5, AC-6, AC-7, AC-10, AC-11, AC-12
- [ ] `php artisan mina:release-gate` → passes → all

## Acceptance-criteria coverage
- AC-1: totals and value sourcing steps, PlotCountsTest · AC-2: stage cards step · AC-3: filter-following steps, PlotCountsTest · AC-4: card click step, PlotCountsTest · AC-5: type cards step, PlotCountsTest · AC-6: size options step, PlotCountsTest · AC-7: money step, PlotCountsTest · AC-8: filter and back navigation step · AC-9: existing behavior step · AC-10: form and import step, PlotCountsTest · AC-11: add stage step, PlotCountsTest · AC-12: no match step, PlotCountsTest · AC-13: mobile layout step

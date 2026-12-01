# Verify: moving between screens · spec 0001 · updated 2026-12-01

_Steps derived from spec 0001 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [ ] Sign in and open two daily screens → both badges show the stored sold and unsold numbers, and the move does not count plots → AC-1
- [ ] Open `/admin` while signed out → the guest is sent to the login page and does not see the sidebar → AC-7
- [ ] Save a sale, including one pointed at another plot, and save one from the income screen. Register a plot, archive it, and restore it. Delete a sale → before the screen answers, both numbers match the plots → AC-3
- [ ] Import a plot file, including a stop part way → the pair is rebuilt once, not on every row, and it includes the rows that stayed saved → AC-4
- [ ] Clear the cache, open one signed in page, then move to another screen → the first page builds both numbers (it may be slow), and the next move only reads them → AC-5
- [ ] Use an office, or a group, with no plots in that group → the badge shows 0, and 0 stays stored → AC-6
- [ ] Force a recount to fail when no older pair exists → both links still show, neither has a number, and the page opens. Fail a recount when an older pair exists → the older pair stays → AC-6
- [ ] Compare the sold badge with plots that are not archived and have a sale → the badge matches `sidebar.plot_counts.sold` from that one recount → AC-2
- [ ] Compare the unsold badge with plots that are not archived and have no sale → the badge matches `sidebar.plot_counts.unsold` from that same recount → AC-2
- [ ] Give one plot two sales → it counts as one sold plot, and it is not also unsold. An archived plot is in neither number → AC-2

## Commands

- [ ] `php artisan test --filter=PlotSidebarCountsTest` → a stored pair, including 0, is read with no plot query; a broken pair is rebuilt once; a plot or sale change refreshes both numbers; an import refreshes once; a missed lock keeps the older pair and a missing pair shows no number → AC-1, AC-2, AC-3, AC-4, AC-5, AC-6

## Acceptance-criteria coverage

- AC-1 covered by the two screen move, and by the test · AC-2 covered by the sold, unsold, and one plot with two sales checks, and by the test · AC-3 covered by the save, archive, and delete check, and by the test · AC-4 covered by the import check, and by the test · AC-5 covered by the empty cache check, and by the test · AC-6 covered by the zero check and the failed recount check, and by the test · AC-7 covered by the signed out check

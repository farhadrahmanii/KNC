# Scope: کابل جدید

کابل جدید is the plot sales back office for staff. They register plots, sell them, track payments, and print sale documents. This plan is one slice: on the live server, a screen staff open every day should appear within a couple of seconds. The size of the office is unknown, so the target is the live server as it is today. Printed sale documents and plot import wait.

**Build approach:** Skateboard (ship the thinnest usable win first, then grow it).
**Workflow:** Prototype (nothing after `/develop`. You rely on the check while building, and your own eye). The project default level of rigor. `/architect` is the recommended first stop for a feature with a real decision, but you can skip it when you already know the build. Any feature can carry its own tag (for example `· GA`) to do more or less.

_These are recommendations to keep your build orderly, not requirements. Skip anything that does not fit. If you already know how to build a feature, use `/develop` and skip `/architect`. You decide when a feature is `done`._

## At a glance

| # | Feature | Phase | Status |
|---|---------|-------|--------|
| 1 | Sign in | Already built | existing |
| 2 | Plots | Already built | existing |
| 3 | Customers | Already built | existing |
| 4 | Sales | Already built | existing |
| 5 | Income | Already built | existing |
| 6 | Finance | Removed | removed |
| 7 | Markets | Already built | existing |
| 8 | Users | Already built | existing |
| 9 | Sale documents | Already built | existing |
| 10 | Home dashboard | Already built | existing |
| 11 | Office extras | Already built | existing |
| 12 | Moving between screens | Release 1 | in-progress |
| 13 | A faster home screen | Release 1 | in-progress |
| 14 | Plot stages and categories management | Release 1 | in-progress |
| 14 | Daily lists | Release 2 | planned |
| 15 | Opening and saving a record | Release 3 | planned |
| 17 | Extra districts and villages | Release 3 | in-progress |
| 18 | Fingerprint login | Release 3 | in-progress |
| 19 | Customer ten fingers and finger search | Release 3 | in-progress |

## Already built

### 1. Sign in · existing
Staff sign in to the back office. A guest is sent to the login page.
code in `app/Providers/Filament/AdminPanelProvider.php`

### 2. Plots · existing
Staff register plots, archive them, and see which ones are sold.
code in `app/Filament/Resources/NumerahaResource.php`

### 3. Customers · existing
Staff keep the people who buy plots.
code in `app/Filament/Resources/CustomersResource.php`

### 4. Sales · existing
A sale links one customer to one plot, with the price and the payments.
code in `app/Filament/Resources/CustomerNumerahaResource.php`

### 5. Income · existing
The same sales, shown as money coming in.
code in `app/Filament/Resources/NumerahaIncomeResource.php`

### 6. Finance · removed
The expense screen was removed. The `finances` table is kept. Income stays in `NumerahaIncomeResource`.

### 7. Markets · existing
The markets the office tracks.
code in `app/Filament/Resources/MarketsResource.php`

### 8. Users · existing
The staff accounts for the back office.
code in `app/Filament/Resources/UserResource.php`

### 9. Sale documents · existing
Staff download the printed sale papers.
code in `app/Http/Controllers/SharwaliTarifa.php`

### 10. Home dashboard · existing
The counts and charts on the first screen after sign in.
code in `app/Filament/Widgets/`

### 11. Office extras · existing
Backups, the activity log, footer settings, and the help pages already in the panel.
code in `app/Filament/Pages/`

## Release 1: Opening the panel

The thinnest win worth shipping. It is both features below, together.

### 12. Moving between screens · in-progress
Every screen waits on work that is not that screen. Cut the shared wait so the live panel feels quicker as you move around.
**Done when:** on the live server, going from one daily screen to another happens within a couple of seconds, and the sold and unsold sidebar counts stay correct.
- [x] Design it (spec): `/architect moving between screens`
- [ ] Build it: `/develop moving between screens`
   - [x] Store and read the pair: no expiry, one database snapshot, lock, a failure writes nothing (AC-2, AC-5, AC-6)
   - [x] Sidebar badges read the pair, and show no number only when it is still missing (AC-1, AC-5, AC-6, AC-7)
   - [x] Rebuild after commit when a plot or a sale changes, and once when an import stops (AC-3, AC-4)
   - [ ] Check by hand: a normal move, a sale save, a true zero, and a missing pair (AC-1, AC-3, AC-6)
spec [0001](../specs/0001-store-sidebar-plot-counts/index.md)
code in `app/Support/PlotSidebarCounts.php`

### 13. A faster home screen · in-progress
The home screen is the first thing staff see. Its counts and charts should show quickly, and stay honest.
**Done when:** on the live server, the home screen shows its counts and charts within a couple of seconds, and the numbers still match the office records.
- [x] Design it (spec): `/architect a faster home screen`
- [ ] Build it: `/develop a faster home screen`
   - [x] Stop the automatic refresh on all three widgets (AC-1)
   - [x] One query per chart, this calendar year, 12 months filled with 0 where empty (AC-2, AC-3, AC-4, AC-5)
   - [x] The sold plots card reads the stored sidebar pair (AC-6, AC-7)
   - [ ] One feature test, then check by hand on the live server (AC-1 to AC-8)
spec [0002](../specs/0002-faster-home-screen.md)
code in `app/Filament/Widgets/`

### 14. Plot stages and categories management · in-progress
Manage plot stages, plot categories (HD, MD, LD, MUR, CC, Schools, Clinics, LC), counts, and stage ownership roles.
**Done when:** each stage displays its category breakdown and only authorized stage owners can view and manage their assigned plots.
- [x] Design it (spec): `/architect plot stages and categories management`
- [ ] Build it: `/develop plot stages and categories management`
   - [ ] Add owner relation to stages (AC-4)
   - [ ] Restrict query visibility based on stage ownership (AC-1)
   - [ ] Implement per-stage category breakdown and counts (AC-2, AC-3)
spec [0001](../specs/0001-plot-stages-categories/index.md)
code in `app/Filament/Resources/NumerahaResource.php`

## Release 2: Daily lists

### 14. Daily lists · planned · needs a decision
Plots, customers, sales, and income are the lists staff open every day.
**Done when:** each of those four lists opens within a couple of seconds on the live server, and the rows and filters still match the records.
- [ ] Design it (spec): `/architect daily lists`

## Release 3: Open and save

### 16. Hostinger VPS Docker deployment · planned · needs a decision
Containerize the KNC application with PHP 8.4 and MySQL 8.4 for one click Hostinger VPS deployment.
**Done when:** the application runs successfully in the Hostinger Docker Manager with automated key generation and persistent storage.
- [ ] Design it (spec): `/architect hostinger vps docker deployment`
spec [0003](../specs/0003-hostinger-docker-deployment/index.md)
code in `Dockerfile`, `docker-compose.yml`

### 17. Extra districts and villages · in-progress
Staff add a missing district or village from settings. The customer form, the responsable section, and the sale create customer popup then list that name under the same province and district parent.
**Done when:** a signed in staff member can add a district or village on the settings places page, and the next customer form open shows that name in the matching list.
- [x] Design it (spec): `/architect extra districts and villages`
- [x] Build it: `/develop extra districts and villages`
   - [x] Add the extra_places table and model (AC-8, AC-12)
   - [x] Merge extra names into the place lists (AC-9, AC-10)
   - [x] Add the settings places page and hub link (AC-1 to AC-7, AC-13, AC-14)
   - [x] Keep the shared customer place selects and leave prints unchanged (AC-9, AC-11, AC-12)
   - [x] Tests, then check by hand on `/admin` (AC-1 to AC-14)
spec [0004](../specs/0004-settings-extra-places/index.md)
code in `app/Filament/Pages/ManagePlaces.php`

### 18. Fingerprint login · in-progress
Staff at an office PC sign in at `/admin/login` with email and password, then an enrolled finger. Both are required once a finger is enrolled. Each staff member enrolls up to two fingers on their profile.
**Done when:** on the local HTTP admin, a correct password plus a matching enrolled finger opens `/admin`, neither one alone does, and a staff member can enroll two fingers on `/admin/my-profile`.
- [x] Design it (spec): `/architect fingerprint login`
- [x] Build it: `/develop fingerprint login`
   - [x] Fingerprint table, helper, and shared secret (AC-9, AC-10, AC-14)
   - [x] Signed fingerprint login routes (AC-2, AC-3, AC-11, AC-13)
   - [x] Login page button, Pashto status, password fallback (AC-1, AC-4, AC-5, AC-6, AC-15, AC-16)
   - [x] Profile enroll and replace for own slots (AC-7, AC-8, AC-16)
   - [x] Activity log and tests (AC-4, AC-8, AC-10, AC-11, AC-12)
spec [0005](../specs/0005-fingerprint-login/index.md)
code in `app/Http/Controllers/FingerprintLoginController.php`, `app/Livewire/FingerprintForm.php`, `tools/fingerprint-helper/`

### 19. Customer ten fingers and finger search · in-progress
Right after a customer is first saved, staff record the customer's ten fingers, one at a time, on the RealScan-G10 or the ZK9500. Staff can then find a customer by one finger. The finger pictures show on the customer details page, and one thumb prints on the sale document PDF.
**Done when:** on an office PC, a new customer's ten fingers can be saved after create, one of those fingers finds that customer from the customers list, the sale form, and the top bar, and the pictures show on `/admin/customers/{id}`.
- [x] Design it (spec): `/architect customer ten fingers and finger search`
- [ ] Build it: `/develop customer ten fingers and finger search`
   - [x] Fingerprint table, helper capture, sync and match, save and picture routes (AC-3, AC-4, AC-14, AC-15, AC-16, AC-18, AC-20)
   - [x] Fingers page after create: ten slots, duplicate warning, missing mark, skip (AC-1, AC-2, AC-5, AC-6, AC-7, AC-21)
   - [x] Finger search from the customers list, then the sale form and the top bar (AC-9, AC-10, AC-11, AC-12, AC-19)
   - [x] Pictures on the details page, list badge and filter, thumb on the sale document PDF (AC-8, AC-13, AC-17)
   - [ ] Tests, then check by hand on an office PC with a reader (AC-1 to AC-21)
spec [0006](../specs/0006-customer-ten-fingerprints/index.md)
code in `app/Http/Controllers/CustomerFingerprintController.php`, `app/Models/CustomerFingerprint.php`, `app/Filament/Resources/CustomersResource/Pages/CustomerFingers.php`, `app/Livewire/CustomerFingerSearch.php`, `tools/fingerprint-helper/`

## Deferred

Out of scope for this pass, kept so the plan stays honest.

- **Faster sale documents**: the printed PDF and Word downloads · needs a decision
- **Faster plot import**: loading many plots from a file · needs a decision
- **Faster other screens**: finance, markets, users, backups, and the activity log · needs a decision
- **A flag on each plot**: only if a sale save becomes slow because the recount is heavy · from spec 0001
- **Counts after edits that skip the panel**: a direct database edit leaves the sidebar pair old until the next rebuild · from spec 0001
- **Real or no sparklines on the home cards**: the small card charts are made up numbers · from spec 0002
- **An index on plot creation dates**: only if the home screen is still slow on the live server after spec 0002 · from spec 0002
- **Rename or delete an extra place**: customer rows store the name as text, so a later rename needs a rule for old records · from spec 0004
- **Print district on sale documents**: the prints still label village as ولسوالی and do not print district · from spec 0004
- **Limit who sees finger pictures**: every signed in staff member can see them today, because the app has no roles · from spec 0006

## Legend

**The decision box.** Every feature that still needs a design carries exactly one, the task whose label ends with `(spec)`. Later steps find it by that `(spec)` suffix. Every other box is work you run, and `/architect` never ticks one.

**Feature lifecycle.** The scope updates as a feature moves.

| State | Set by | The feature shows |
|---|---|---|
| `planned` · needs a decision | `/scope` | one box: `Design it (spec): /architect <feature>` |
| `in-progress` (designed) | `/architect` when the spec is captured | `Design it` ticked, spec linked, `Build it: /develop <feature>` plus 2 to 5 milestones, then the closing boxes for the tier |
| `in-progress` (building) | `/develop` | milestone boxes tick one by one, code pointer filled |
| `in-progress` (verified) | `/check verify` | `Build it` and milestones ticked, `Verify it` ticked |
| `done` | you, when you decide it is | boxes you ran ticked, skipped ones marked skipped |

- **Next step** = the first unticked box (always a command or a tracked milestone).
- **needs a decision** = `/architect` first. Otherwise go straight to `/develop`. The tag drops once the spec is captured.
- **Status** moves `planned` → `in-progress` → `done`. `existing` was already shipped before this workflow. `dropped` is taken out of scope and kept for history.
- **Approach tag** beside a heading (for example `· Facade`) overrides the project default for that feature. No tag means it inherits Skateboard.
- **Workflow tier tag** beside a heading (for example `· GA`) sets that feature's rigor above or below Prototype. No tag inherits Prototype.
- **Workflow** on the header is the project default. Prototype means nothing after `/develop`. Alpha adds `/check verify`. Beta adds `/test`. GA adds a fresh model `/check review`, then `/document`.
- **Pointer line** (`spec <n>` · `code in <path>`): the spec link is added by `/architect`, the code path by `/develop`. It appears only once those exist.

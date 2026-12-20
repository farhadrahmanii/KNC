# 0004. Add extra districts and villages from settings

**Date**: 2026-12-19
**Status**: In Progress

## Summary

Staff will add a missing district or village from a settings page. Each new name stays under the same province and district parent the current lists already use. The customer form, the responsable section, and the sale create customer popup then show that name the next time they open. The old places file stays the base list. Customer rows still store the chosen names as text.

Decision history is in [rationale.md](rationale.md). Checks are in [verify.md](verify.md).

## Requirements

**User stories**:
- As a staff member, I want to add a missing district or village in settings, so I can pick it on the customer form.
- As a staff member, I want each added name to stay under its province and district, so the cascading lists stay correct.

**Acceptance criteria**:
- **AC-1**: The settings hub shows a places link. Opening it shows the places page.
- **AC-2**: Staff can add a district by picking a province from the file and typing a name. After save, the extras list shows kind, province, district, name, and the date added.
- **AC-3**: Staff can add a village by picking a province, picking a district from the file or from extras for that province, and typing a name.
- **AC-4**: After a successful add, a Pashto success notice shows, the add fields clear, and the extras list refreshes.
- **AC-5**: A name that is empty or only spaces is refused. Names are trimmed. A name longer than 191 characters is refused.
- **AC-6**: Adding a district without a province, or a village without a province and a district, is refused.
- **AC-7**: A name that already exists under the same parent, in the file or in `extra_places`, is refused with a Pashto message. The same name under another parent is allowed.
- **AC-8**: If two staff add the same name at the same moment, only one row is stored. The other save shows the duplicate message.
- **AC-9**: The next time staff open the customer form, the responsable section, or the sale create customer popup, the district and village lists include the extra names for the chosen parent, together with the file names.
- **AC-10**: Provinces stay the 34 names from the file. This page cannot add, rename, or delete a province, district, or village.
- **AC-11**: An old customer whose saved place is not in the merged list still shows that saved value on edit.
- **AC-12**: Customer rows still store province, district, and village as text. Printed sale documents stay unchanged.
- **AC-13**: Any signed in staff member can open the places page and save. A guest is sent to `/admin/login`.
- **AC-14**: When no extra place has been added, the list shows a short Pashto empty message and the add fields stay usable.

## Decision

**Chosen option**: Option 1: Extra places table, file stays the base

Staff add extra districts and villages on a settings hub page. The JSON file stays the base list. `AfghanistanPlaces` merges extras from `extra_places` when it builds district and village options. Customer rows keep storing names as text.

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

`customers` (unchanged):
- `province`, `district`, `village`: nullable text
- `responsable_province`, `responsable_district`, `responsable_village`: nullable text
- No foreign key to places

`extra_places` (new):
- `id`: primary key
- `kind`: required string, `district` or `village`
- `province`: required string, 191
- `district`: string, 191. Empty string on a district row. Required text on a village row. Empty string is used so the unique index works on MySQL, which treats NULL as distinct.
- `name`: required string, 191, stored trimmed
- `created_at`, `updated_at`
- Unique on (`kind`, `province`, `district`, `name`)
- No foreign key to `customers`

`database/data/afghanistan-places.json` (unchanged):
- Base map of province to district to village names
- Read only

**State transitions**:
- An extra place is created. It is never renamed or deleted in this feature.

**API surface**:

This feature has no public HTTP API. Surfaces are Filament screens behind `/admin`.

| Surface | Method | Key inputs | Key outputs | Auth | Key errors |
|---|---|---|---|---|---|
| Settings hub places link | GET | none | link to the places page | signed in staff | guest to login |
| Places page | GET | none | add fields, extras list or empty message | signed in staff | guest to login |
| Add district | Livewire save | province, name | new `extra_places` row, Pashto notice, cleared fields, refreshed list | signed in staff | missing parent, empty name, too long, duplicate |
| Add village | Livewire save | province, district, name | new `extra_places` row, Pashto notice, cleared fields, refreshed list | signed in staff | missing parent, empty name, too long, duplicate |
| Customer place lists | form load | chosen province, chosen district, current saved value | merged province, district, village options | signed in staff | none beyond current form errors |

**Value sourcing**:

| Action | Value produced / displayed | Source |
|---|---|---|
| Places page province picker | province options | keys of the JSON file, via `AfghanistanPlaces::provinces()` |
| Places page district picker | district options for the chosen province | JSON districts for that province, plus `extra_places` rows with `kind` = `district` and that `province` |
| Add district | stored `kind` | fixed value `district` |
| Add district | stored `province` | province picker |
| Add district | stored `district` | empty string |
| Add district | stored `name` | name field, trimmed |
| Add village | stored `kind` | fixed value `village` |
| Add village | stored `province` | province picker |
| Add village | stored `district` | district picker |
| Add village | stored `name` | name field, trimmed |
| Duplicate check | whether the name is taken | trimmed name compared with the JSON list for that parent, and with `extra_places` for that `kind`, `province`, and `district` |
| Extras list | kind, province, district, name, date | `extra_places.kind`, `province`, `district`, `name`, `created_at` |
| Extras list empty message | the empty text | fixed Pashto string on the page |
| Success notice | notice title | fixed Pashto string |
| Customer district list | options | `AfghanistanPlaces::districts(province)`, file plus extras |
| Customer village list | options | `AfghanistanPlaces::villages(province, district)`, file plus extras |
| Customer province list | options | `AfghanistanPlaces::provinces()`, file only |
| Edit customer place fields | saved province, district, village | `customers` text columns, including `responsable_` fields |
| Saved name missing from merged list | option shown for that field | current field value, already injected by `placeSelect` |
| Customer save | stored place text | the chosen option labels, written to the same customer columns as today |

**Key invariants**:
- A village extra always has a non empty `province` and `district`.
- A district extra always has a non empty `province` and an empty `district`.
- Uniqueness is per parent. The same village name may exist under two districts.
- Duplicate means the same trimmed name under the same parent, in the file or in `extra_places`.
- Inner spaces in a name are kept as typed. Only ends are trimmed.
- Match is exact after trim. No case folding.
- Provinces are never written to `extra_places`.
- Customer place columns stay text. Printed documents keep reading that text.
- `AfghanistanPlaces` still returns empty lists when province or district is missing, as it does today.

**Security model**:
- Any signed in staff member may open the places page and add a name, same as the other settings screens.
- A guest is sent to `/admin/login`.
- No new role. User id 1 is not special for this page.
- Place names are office reference data, not a new class of secret.

**Configuration required**:
- None. No new env vars.

**Critical test scenarios**:
- Happy path: add a district under کابل, then add a village under that new district, then open the customer form and see both names, verifies **AC-2**, **AC-3**, **AC-9**
- Happy path: settings hub shows the places link, verifies **AC-1**
- Happy path: after save, Pashto notice, cleared fields, refreshed list with kind, parents, name, and date, verifies **AC-4**
- Failure case: empty name, missing parent, name longer than 191, verifies **AC-5**, **AC-6**
- Failure case: add پغمان under کابل again, refused; same village name under another district, allowed, verifies **AC-7**
- Failure case: two inserts of the same unique key, one row remains, verifies **AC-8**
- Failure case: empty extras table shows the Pashto empty message, verifies **AC-14**
- Auth: guest hitting the places page is sent to login, verifies **AC-13**
- Unchanged: provinces still 34, no rename or delete action, customer columns still text, prints unchanged, old saved name still shown on edit, verifies **AC-10**, **AC-11**, **AC-12**

## Build plan

Build approach is Skateboard: ship the thinnest usable whole first. The thinnest whole is one path: add a name in settings, then see it on the customer lists. Later growth such as rename or delete is out of this spec.

1. [x] Add the `extra_places` migration, guarded with `Schema::hasTable`, and the `ExtraPlace` model with fillable fields and the unique key. Safe on live data: new empty table, no change to `customers`. Satisfies **AC-8**, **AC-12**
2. [x] Teach `AfghanistanPlaces` to merge extra districts and villages from `extra_places` on each list read. Keep province lists file only. Keep the current empty list rules. Satisfies **AC-9**, **AC-10**
3. [x] Add a Filament places page and a settings hub link in group `سیستم`. Pashto labels. Add district, add village, list extras newest first, empty message, trim, required parent, max 191, duplicate check against file and table, Pashto success and error notices, clear fields after save. No edit, no delete. Satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**, **AC-13**, **AC-14**
4. [x] Leave `CustomersResource::placeSelect` as the shared list builder so the customer form, the responsable section, and the sale popup all read the merged lists. Keep injecting a saved value that is missing from the list. Do not change printed documents. Satisfies **AC-9**, **AC-11**, **AC-12**
5. [x] Add tests for merge, duplicate against the file, unique index, and guest access. Then check by hand on `/admin`. Satisfies **AC-1** through **AC-14**

## Consequences

**Positive**:
- Staff can add a missing district or village without a code change or a file edit.
- The cascading lists stay parent linked.
- Live customer text and printed documents keep working.

**Negative / tradeoffs**:
- List loads now read a table as well as the file.
- Duplicate checks must look at both sources.
- A wrong name cannot be renamed or removed from this page. Staff would need a later change, or a direct database edit.
- Empty string for `district` on a district row is a MySQL unique index workaround. Readers must treat empty as "no parent district".

**Neutral**:
- New table `extra_places`. No backfill.
- `npm run build` is not needed unless new Tailwind classes are added.
- Help articles are unchanged unless someone later asks to document the new screen.

## Follow-up

- [x] This feature is enrolled on the scope as Extra districts and villages.
- [ ] Rename or delete of an extra name is out of this spec. Customer rows store text, so a later rename would need a rule for old records.
- [ ] Printed sale documents still label village as ولسوالی and do not print district. That print fix is a separate change.
- [ ] After the build, `/sync` should mention extra places in `AGENTS.md` if the places lists are no longer file only.

# Verify: extra districts and villages · spec 0004 · updated 2026-12-20

_Steps derived from spec 0004 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [ ] Sign in, open `/admin/settings-hub`, open ولسوالی او کلی → the places page opens → AC-1
- [ ] Pick کابل, add a new district → Pashto success, fields clear, list shows kind, province, empty district, name, and date → AC-2, AC-4
- [ ] Pick کابل and that new district, add a village → the village appears in the extras list → AC-3, AC-4
- [ ] Open `/admin/customers/create`, pick کابل → the new district is in the list; pick it → the new village is in the list → AC-9
- [ ] Repeat on the responsable section and the sale create customer popup → the same extra names appear → AC-9
- [ ] Add پغمان under کابل again → refused with a Pashto duplicate message → AC-7
- [ ] Leave the name empty or only spaces → refused → AC-5
- [ ] Try to add a village with no district → refused → AC-6
- [ ] Open the page with no extras → Pashto empty message, add fields still usable → AC-14
- [ ] Open `/admin/manage-places` as a guest → sent to `/admin/login` → AC-13
- [ ] Edit an old customer whose saved village is not in the file → the saved value still shows → AC-11
- [ ] Province list still has 34 names; the places page has no rename or delete → AC-10
- [ ] Printed sale documents stay unchanged → AC-12
- [ ] Places page province picker lists file provinces from `AfghanistanPlaces::provinces()` → AC-2
- [ ] Places page district picker lists file districts plus extra district rows for that province → AC-3
- [ ] After adding a district, the stored row has kind `district`, the chosen province, empty district, and the trimmed name → AC-2
- [ ] After adding a village, the stored row has kind `village`, the chosen province and district, and the trimmed name → AC-3
- [ ] Duplicate check uses the trimmed name against the file list and `extra_places` for that parent → AC-7
- [ ] Extras list columns come from `extra_places.kind`, `province`, `district`, `name`, `created_at` → AC-2
- [ ] Empty message and success notice are the fixed Pashto strings on the page → AC-4, AC-14
- [ ] Customer district and village lists come from `AfghanistanPlaces::districts()` and `villages()`, file plus extras → AC-9
- [ ] Customer province list stays file only → AC-10
- [ ] Edit customer place fields still read `customers` text columns, including `responsable_` fields → AC-11, AC-12
- [ ] A saved name missing from the merged list is still shown by `placeSelect` → AC-11
- [ ] Customer save still writes the chosen labels to the same text columns → AC-12

## Commands

- [ ] `php artisan test --filter=ExtraPlacesTest` → guest redirect, hub link, page render, add district and village, duplicates, validation, unique index, empty list → AC-1, AC-2, AC-3, AC-4, AC-5, AC-6, AC-7, AC-8, AC-9, AC-13, AC-14
- [ ] `php artisan test --filter=AfghanistanPlacesTest` → file lists still cascade, extras join the lists → AC-9, AC-10
- [ ] `php artisan migrate:status` → `2026_12_19_160000_create_extra_places_table` ran → AC-8, AC-12

## Acceptance-criteria coverage

- AC-1 covered by the settings hub step and ExtraPlacesTest · AC-2 covered by the add district step and ExtraPlacesTest · AC-3 covered by the add village step and ExtraPlacesTest · AC-4 covered by the success and clear fields step and ExtraPlacesTest · AC-5 covered by the empty name step and ExtraPlacesTest · AC-6 covered by the missing parent step and ExtraPlacesTest · AC-7 covered by the duplicate step and ExtraPlacesTest · AC-8 covered by the unique index test · AC-9 covered by the customer form steps and both tests · AC-10 covered by the province count step and AfghanistanPlacesTest · AC-11 covered by the old customer edit step · AC-12 covered by the prints unchanged step · AC-13 covered by the guest step and ExtraPlacesTest · AC-14 covered by the empty list step and ExtraPlacesTest

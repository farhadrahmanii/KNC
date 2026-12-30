# Verify: Customer ten fingers and finger search · spec 0006 · updated 2026-12-30
_Steps derived from spec 0006 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

Steps under UI / manual need an office PC with a reader and the helper reinstalled from `tools/fingerprint-helper/install.ps1`.

## UI / manual
- [ ] Create a customer on `/admin/customers/create` → you land on `/admin/customers/{id}/fingers` for that customer        → AC-1
- [ ] On the fingers page pick a slot, the customer presses once → the picture shows in that slot and the count goes up        → AC-2
- [ ] Press badly, or let the time run out → a Pashto note shows, nothing is saved, the retry button starts a new press        → AC-3
- [ ] Mark a slot "نشته" with each of the three reasons → the slot shows the reason        → AC-4
- [ ] Press a finger that another customer already has → the warning shows that customer's name, code and a link. "نه" saves nothing, "هو" saves it        → AC-5
- [ ] Unplug the reader or stop the helper, open the fingers page → a Pashto note and the skip button show, skip opens the details page, the customer stays saved        → AC-6
- [ ] Take a recorded finger again, and change a missing mark to a taken finger → the old picture is replaced        → AC-7
- [ ] On `/admin/customers` → the "ګوتې" badge shows `n / 10` (green at 10), and the "نیمګړې ګوتې" filter lists only unfinished sets        → AC-8
- [ ] On `/admin/customers` press "د ګوتې له لارې لټون", then a recorded finger → the details page of that customer opens        → AC-9
- [ ] On the sale form press the finger button beside the customer field, then a recorded finger → that customer is selected in the field        → AC-10
- [ ] On any other admin page press the finger icon in the top bar, then a recorded finger → the details page of that customer opens        → AC-11
- [ ] Search with a finger nobody has recorded → a Pashto "no match" note shows, the retry button starts a new press        → AC-12
- [ ] Open `/admin/customers/{id}` → ten slots: a picture for a recorded finger, the reason for a missing one, "نه ده ثبت شوې" otherwise, and a link to the fingers page        → AC-13
- [ ] Sign out and open a picture URL `/customers/{id}/fingerprints/1/image` → you are sent to `/admin/login`        → AC-14
- [ ] Look in `storage/app/customer_fingerprints/{id}/` → the `.enc` files do not open as pictures, and nothing is under `storage/app/public`        → AC-14
- [ ] Open the activity log after the steps above → enroll, replace, missing, search (found and not found) and the details page view are listed, with no template or picture text        → AC-16
- [ ] Download the sale document PDF for a customer with a right thumb, with only a left thumb, and with neither → right thumb, left thumb, nothing        → AC-17
- [ ] Record and search on the RealScan-G10 and on the ZK9500 → both work, and the `reader` column holds `realscan` or `zk9500`        → AC-18
- [ ] Restart the helper, then search → the first search downloads every template, later searches answer within 3 seconds        → AC-19
- [ ] Record a finger on one PC, then search for it on a second PC → it is found (the sync brings the new finger)        → AC-19
- [ ] Mark a recorded finger missing, then search with it → no match (the sync drops it from the helper)        → AC-19
- [ ] Delete a customer from the edit page → the rows are gone and `storage/app/customer_fingerprints/{id}` is gone        → AC-20
- [ ] Empty `FINGERPRINT_HELPER_SECRET`, run `php artisan config:clear` → the three search buttons are hidden, the fingers page shows the "not active on this site" note with the skip button        → AC-21
- [ ] Read every label, note and notice on the screens above → all Pashto        → AC-21

## Commands
- [ ] `php artisan test --filter=CustomerFingerprintTest` → 12 tests pass        → AC-1, AC-4, AC-7, AC-8, AC-13, AC-14, AC-15, AC-16, AC-17, AC-20, AC-21
- [ ] `php artisan test` → the whole suite passes, staff fingerprint login included        → AC-1 to AC-21
- [ ] `php artisan migrate:status` → `2026_12_30_120000_create_customer_fingerprints_table` has run        → AC-15
- [ ] `powershell -File tools/fingerprint-helper/install.ps1 -Secret <secret>` on an office PC → "Fingerprint helper is running"        → AC-18

## Acceptance-criteria coverage
- AC-1 create redirect (manual, test) · AC-2 capture and picture (manual) · AC-3 unclear press (manual, bad upload test) · AC-4 missing mark (manual, test)
- AC-5 duplicate warning (manual) · AC-6 helper down and skip (manual) · AC-7 redo (manual, test) · AC-8 badge and filter (manual, test)
- AC-9 list search (manual, search result test) · AC-10 sale form pick (manual) · AC-11 top bar search (manual) · AC-12 no match (manual, test)
- AC-13 details slots (manual, test) · AC-14 pictures locked away (manual, test) · AC-15 templates encrypted (test) · AC-16 activity log (manual, test)
- AC-17 PDF thumb (manual, test) · AC-18 both readers (manual) · AC-19 search speed and sync (manual, sync test) · AC-20 delete (manual, test)
- AC-21 Pashto and empty secret (manual, test)

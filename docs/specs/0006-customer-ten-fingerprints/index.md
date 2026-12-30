# 0006. Customer ten finger registration and finger search

**Date**: 2026-12-30
**Status**: In Progress

## Summary

Staff register all ten fingers of a customer right after the customer is first saved, one finger at a time, on the RealScan-G10 or the ZK9500. Each finger keeps a template (a small math summary used for matching) and a picture, both encrypted. Staff can then find a customer by one finger from the customers list, the sale form, or the top bar. The pictures show on the customer details page, and one thumb prints on the sale document PDF. It reuses the Windows helper and the shared secret from spec 0005, so no new server software is needed.

## Requirements

**User stories**:
- As a staff member, I want to record a new customer's ten fingers right after I save them so that the customer can be found later by finger.
- As a staff member, I want to press one finger and get the matching customer so that I do not depend on names or tazkira numbers.
- As a staff member, I want to see a customer's finger pictures on their details page so that I can check who they are.
- As the office owner, I want the pictures and templates locked away so that a stolen backup shows no fingerprints.

**Acceptance criteria**:
- **AC-1**: After a plain create on `/admin/customers/create`, staff land on the fingers page `/admin/customers/{id}/fingers` for that customer.
- **AC-2**: The fingers page shows ten slots with Pashto finger names. Staff pick a slot, the customer presses once, and the page shows the captured picture in that slot.
- **AC-3**: An unclear press is refused with a Pashto note and nothing is saved. Staff may press again.
- **AC-4**: Staff can mark a slot as missing with one reason from a fixed Pashto list: cut off, injured, cannot be read.
- **AC-5**: When a pressed finger matches a finger of a different customer, the page shows that customer's name and code with a link, and asks staff to continue or cancel. Continue saves it. Cancel saves nothing.
- **AC-6**: When the helper or reader is not working, the fingers page shows a Pashto note and a skip button. Skip leaves the customer saved with an unfinished set.
- **AC-7**: Any signed in staff member can redo a finger or change a missing mark at any time from the fingers page. A redo replaces the old template and picture.
- **AC-8**: The customers list shows a badge with the number of recorded fingers out of 10, and a filter for unfinished sets. An unfinished set blocks nothing.
- **AC-9**: A finger search button on `/admin/customers` opens the details page of the matching customer.
- **AC-10**: A finger search button next to the customer field on the sale form selects the matching customer in that field.
- **AC-11**: A finger search button in the top bar of every admin page opens the details page of the matching customer.
- **AC-12**: When no customer matches, a Pashto note says so and a try again button starts a new press.
- **AC-13**: The customer details page `/admin/customers/{id}` shows the ten slots: the picture for a recorded finger, the reason for a missing one, and an empty state otherwise. It links to the fingers page.
- **AC-14**: Pictures are stored outside the public folder, encrypted with `APP_KEY`. They are served only to a signed in staff member. A guest is sent to `/admin/login`.
- **AC-15**: Templates are stored encrypted with `APP_KEY`, and are sent only to a signed in staff member.
- **AC-16**: Enroll, replace, missing mark, search (found or not found), and opening the pictures on the details page are written to the activity log. Templates and pictures are never written to it.
- **AC-17**: The sale document PDF prints the customer's right thumb. If the right thumb is missing it prints the left thumb. If neither is recorded it prints nothing there.
- **AC-18**: Both readers work for registration and for search. The row records which reader took the finger.
- **AC-19**: With 20,000 stored templates, a search on an office PC answers within 3 seconds once that PC has synced once.
- **AC-20**: Deleting a customer deletes that customer's fingerprint rows and picture files.
- **AC-21**: All labels, notes, and notices are in Pashto. When `FINGERPRINT_HELPER_SECRET` is empty, the search buttons are hidden and the fingers page shows the "not active on this site" note with the skip button.

## Decision

**Chosen option**: Option 1: Extend the office PC helper, match on the office PC

The existing C# helper gains a one press capture that returns a template and a PNG picture, plus a match against a template cache it keeps in memory. Laravel stores both encrypted and serves them to signed in staff.

**Implementation skills**: `testing-php` (`filamentphp/filament`, `.agents/skills/testing-php/`) · `designing-php-apis` (`filamentphp/filament`, `.agents/skills/designing-php-apis/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

`customers` (unchanged). New relation `fingerprints` (has many).

`customer_fingerprints` (new):
- `id`: primary key
- `customer_id`: required FK to `customers.id`, cascade delete
- `finger`: required unsigned tiny integer, 1 to 10
- `status`: required string, `enrolled` or `missing`
- `missing_reason`: nullable string, `cut`, `injured`, or `unreadable`. Set only when `status` is `missing`
- `template`: nullable long text, SourceAFIS template as base64, `encrypted` cast. Null when missing
- `image_path`: nullable string (191), path on the `local` disk. Null when missing
- `reader`: nullable string, `realscan` or `zk9500`. Null when missing
- `captured_by`: nullable FK to `users.id`, null on delete
- `created_at`, `updated_at`
- Unique on (`customer_id`, `finger`). Index on `updated_at` (the sync reads by it)

Finger numbers and Pashto names (constants on the model, `CustomerFingerprint::FINGERS`):

| # | Finger | Pashto label |
|---|---|---|
| 1 | right thumb | ښي لاس بټه ګوته |
| 2 | right index | ښي لاس د شهادت ګوته |
| 3 | right middle | ښي لاس منځنۍ ګوته |
| 4 | right ring | ښي لاس د ګوتمۍ ګوته |
| 5 | right little | ښي لاس کوچنۍ ګوته |
| 6 | left thumb | کیڼ لاس بټه ګوته |
| 7 | left index | کیڼ لاس د شهادت ګوته |
| 8 | left middle | کیڼ لاس منځنۍ ګوته |
| 9 | left ring | کیڼ لاس د ګوتمۍ ګوته |
| 10 | left little | کیڼ لاس کوچنۍ ګوته |

Missing reasons (`CustomerFingerprint::MISSING_REASONS`): `cut` پرې شوې · `injured` ټپي · `unreadable` نه لوستل کېږي.

Picture file: `customer_fingerprints/{customer_id}/{finger}.enc` on the `local` disk (`storage/app`). Content is `Crypt::encryptString(base64 of the PNG bytes)`. A redo overwrites the same file.

**State transitions**:
- A slot is empty, then `enrolled` or `missing`. Either one can change to the other or be redone. Changing to `missing` clears `template`, `image_path`, `reader` and deletes the file.
- A set is finished when the customer has ten rows. Nothing is stored for this, it is counted.

**API surface**:

Laravel routes sit in `routes/web.php` under `auth` and `throttle:60,1`, in a new `CustomerFingerprintController`. Every one answers 404 when `FingerprintLoginController::isAvailable()` is false, except the picture route.

| Surface | Method | Key inputs | Key outputs | Auth | Key errors |
|---|---|---|---|---|---|
| `/admin/customers/{record}/fingers` (resource page `Pages\CustomerFingers`) | GET | customer id | ten slots, helper state, skip button | signed in staff | 404 unknown customer |
| `/fingerprint/customers/templates` | GET | `since` (optional ISO time) | `synced_at`, `ids` (every enrolled `customer_id:finger`), `changed` (list of `id`, `template` with `updated_at >= since`, or all when `since` is absent) | signed in staff | 404 secret empty, 429 |
| `/fingerprint/customers/{customer}/fingers/{finger}` | POST | `template` (base64), `image` (base64 PNG), `reader` | `finger`, `status`, picture URL | signed in staff | 422 bad finger, bad template, not a PNG, over 4 MB |
| `/fingerprint/customers/{customer}/fingers/{finger}/missing` | POST | `reason` | `finger`, `status`, `reason` | signed in staff | 422 bad finger or reason |
| `/fingerprint/customers/search-result` | POST | `id` (`customer_id:finger`, or null for no match) | when found: `customer_id`, `name`, `customer_code`, `url`. When not: empty object | signed in staff | 422 unknown id |
| `/customers/{customer}/fingerprints/{finger}/image` (`customer.fingerprint.image`) | GET | customer id, finger | PNG bytes, `Cache-Control: no-store, private` | signed in staff | 404 no enrolled row or file |
| Helper `/sync` | POST | `ids`, `changed`, `synced_at` | `count` of cached templates | local helper | bad body |
| Helper `/sync` | GET | none | `synced_at` the helper holds, or null after a restart | local helper | none |
| Helper `/capture` | POST | `exclude` (optional prefix such as `12:`) | `template`, `image` (base64 PNG), `reader`, and `match` (a cached `id`) when another customer's finger scores 40 or more | local helper | `no_reader`, `poor_quality`, `timeout`, `glass_not_clear` |
| Helper `/match` | POST | none | `id` of the best cached template scoring 40 or more, or no `id` | local helper | `no_reader`, `poor_quality`, `timeout`, `glass_not_clear` |
| Finger search modal (Livewire `CustomerFingerSearch`) | browser | mode `open` or `pick` | redirect to the customer page, or a `customer-finger-matched` event with the customer id | signed in staff | helper down note |
| Sale document PDF `download.soldDocs` | GET | sale id | PDF with the thumb picture | signed in staff | unchanged |

The helper's `/health`, `/identify`, and `/enroll` stay as they are. Staff login does not change.

**Value sourcing**:

| Action | Value produced / displayed | Source |
|---|---|---|
| Create redirect | fingers page URL | `CreateCustomers::getRedirectUrl()` returns `CustomersResource::getUrl('fingers', ['record' => $this->record])`. "Create and create another" keeps its normal behaviour |
| Fingers page | slot state and picture | `customer_fingerprints` rows of that customer, picture from the image route |
| Fingers page | finger names, reasons | `CustomerFingerprint::FINGERS`, `MISSING_REASONS` |
| Fingers page | helper state | `fingerprintHelper.isReady()` from `resources/views/filament/fingerprint/helper.blade.php` |
| Skip button | target | `CustomersResource::getUrl('view', ['record' => $record])` |
| Sync (browser) | `since` | helper `GET /sync`. Null means send no `since` and get everything |
| Sync (Laravel) | `synced_at` | `now()` read before the query, ISO 8601 |
| Sync (Laravel) | `ids` | every row with `status = enrolled`, as `customer_id:finger` |
| Sync (Laravel) | `changed` | enrolled rows with `updated_at >= since`, decrypted `template` |
| Sync (helper) | cache | apply `changed` by `id`, drop every cached id not in `ids`, keep `synced_at`. Memory only, lost on helper restart |
| Capture | `template` | SourceAFIS template of the one press, 500 DPI, as in `Template()` |
| Capture | `image` | the same raw 8 bit grey pixels, written as PNG by `System.Drawing` |
| Capture | `reader` | `realscan` when `HasRealScan()`, otherwise `zk9500` |
| Capture | `match` | best cached template whose id does not start with `exclude`, score 40 or more (`MatchScore`) |
| Duplicate warning | other customer's name and code | `POST search-result` is not used here. The page calls Livewire `otherCustomer(int $id)` which reads `customers.name`, `customers.customer_code` |
| Save finger | `customer_id`, `finger` | route parameters |
| Save finger | `status` | `enrolled` |
| Save finger | `template`, `reader` | request body, from helper `/capture` |
| Save finger | `image_path` | `customer_fingerprints/{customer_id}/{finger}.enc` |
| Save finger | `captured_by` | `auth()->id()` |
| Mark missing | `missing_reason` | request `reason`, must be in `MISSING_REASONS` |
| List badge | recorded count | `withCount('fingerprints')`, shown as `{n} / 10`, green at 10, otherwise warning colour |
| List filter | unfinished | `has('fingerprints', '<', 10)` |
| Search | matched `id` | helper `/match` against its cache |
| Search result | `name`, `customer_code` | `customers` row of the id's customer, after checking that an enrolled row with that customer and finger exists |
| Search result | `url` | `CustomersResource::getUrl('view', ...)` |
| Sale form pick | selected customer | `customer-finger-matched` event sets the form state `customer_id` |
| Details page | ten slots | `customer_fingerprints` rows, picture from the image route |
| Picture route | PNG bytes | `base64_decode(Crypt::decryptString(file at image_path))`, the path read from the row, never from the request |
| PDF thumb | which finger | finger 1 if enrolled, else finger 6 if enrolled, else none |
| PDF thumb | picture | decrypted to `storage/app/tmp/thumb-{uuid}.png`, passed to `numerahDocs.blade.php` as `$thumb_image` (path or null), file deleted after the PDF is sent |
| PDF thumb | caption | fixed Pashto text «د ګوتې نښه» |
| Activity log | event | `customer_fingerprint_enroll`, `customer_fingerprint_replace`, `customer_fingerprint_missing`, `customer_fingerprint_search` (property `found` true or false), `customer_fingerprints_viewed` |
| Activity log | actor and subject | `auth()->user()`, the customer when known, plus `finger` |

**Key invariants**:
- A customer has at most ten fingerprint rows, one per finger number.
- An `enrolled` row has a template, a picture file, and a reader. A `missing` row has a reason and none of those.
- A picture is never on the `public` disk and never has a public URL.
- The picture path comes from the row. A request never supplies a path.
- Templates and pictures never appear in the activity log or in an error message.
- The helper holds templates in memory only. It never writes them to disk.
- Staff login (`/identify`, `/enroll`, `user_fingerprints`) is untouched.

**Security model**:
- Every route needs a signed in staff member. There are no roles, by the owner's choice: all staff may enroll, search, redo, and view pictures. Every such action is logged.
- Fingerprints are biometric data of customers. Treat them as the most sensitive data in the system. No named regulation was given. The practical rules are: encrypted at rest, served only after sign in, logged on use.
- Templates leave the server for the office PC on sync. They pass through the signed in browser to the helper on `127.0.0.1`, and stay in the helper's memory until it stops.
- The helper answers only the origins in `install.ps1`, as today.
- Uploaded pictures are checked: valid base64, PNG signature, `getimagesizefromstring` reports `image/png`, at most 4 MB decoded. Templates: base64, at most 8192 characters, same rule as `FingerprintForm`.
- A changed `APP_KEY` makes every template and picture unreadable. All fingers must then be taken again.
- Backups made by Spatie Backup include `storage/app/customer_fingerprints` only if that folder is in the backup config. See Follow-up.

**Configuration required**:
- No new variables. The feature is on when `FINGERPRINT_HELPER_SECRET` is set, as in spec 0005.
- `install.ps1` must add `System.Drawing.dll` to the compiler references, and the helper must be reinstalled on each office PC.

**Critical test scenarios**:
- Happy path: create a customer, land on the fingers page, save ten fingers, the badge shows 10 / 10, verifies **AC-1**, **AC-2**, **AC-8**
- Save: a posted template and PNG create an enrolled row and an encrypted file that is not a readable PNG on disk, verifies **AC-14**, **AC-15**
- Redo and missing: a second post replaces the row and file, a missing mark clears template and file, verifies **AC-4**, **AC-7**
- Bad upload: a JPEG, an oversized picture, finger 11, or an unknown reason gets 422 and saves nothing, verifies **AC-3**, **AC-4**
- Auth: a guest is redirected to `/admin/login` on every route including the picture, verifies **AC-14**, **AC-15**
- Sync: with `since`, only newer rows are in `changed` and a row marked missing is absent from `ids`, verifies **AC-19**
- Search result: a known id returns name, code, and URL and logs `found` true. Null logs `found` false, verifies **AC-9**, **AC-12**, **AC-16**
- PDF: right thumb enrolled prints it, right missing and left enrolled prints the left, none prints nothing, verifies **AC-17**
- Delete: deleting a customer removes rows and the folder, verifies **AC-20**
- Secret empty: routes answer 404 and the buttons are hidden, verifies **AC-21**
- By hand on an office PC: duplicate warning, reader unplugged skip, both readers, search speed, verifies **AC-5**, **AC-6**, **AC-18**, **AC-19**

## Build plan

Skateboard: the thinnest usable whole is "register fingers, then find the customer from the list". The sale form, top bar, and PDF grow from it.

1. Add the `customer_fingerprints` migration, the `CustomerFingerprint` model (constants, `encrypted` cast), the `Customers::fingerprints()` relation, and a `deleting` hook on `Customers` that removes the picture folder. Safe on live data: new table only. Satisfies **AC-14**, **AC-15**, **AC-20**
2. Extend the helper: `/capture` (one press, template, PNG, reader, optional duplicate match), `/sync` (GET and POST, memory cache), `/match`. Add `System.Drawing.dll` in `install.ps1`. Satisfies **AC-2**, **AC-3**, **AC-5**, **AC-18**, **AC-19**
3. Add `CustomerFingerprintController` with the templates sync, save finger, mark missing, and picture routes, with validation and activity log. Satisfies **AC-3**, **AC-4**, **AC-7**, **AC-14**, **AC-15**, **AC-16**
4. Add the resource page `Pages\CustomerFingers` (`/{record}/fingers`) with the ten slots, capture, duplicate warning, missing mark, helper down note, and skip. Redirect `CreateCustomers` to it. Satisfies **AC-1**, **AC-2**, **AC-4**, **AC-5**, **AC-6**, **AC-7**, **AC-21**
5. Add the search result route and the `CustomerFingerSearch` Livewire modal, then the finger search header action on the customers list. Satisfies **AC-9**, **AC-12**, **AC-16**, **AC-19**
6. Show the ten slots on the details page with a link to the fingers page, and log the view. Add the list badge and the unfinished filter. Satisfies **AC-8**, **AC-13**, **AC-16**
7. Add the search button to the sale form customer field (mode `pick`) and to the top bar through a render hook in `AdminPanelProvider` (mode `open`). Satisfies **AC-10**, **AC-11**, **AC-21**
8. Print the thumb on the sale document PDF: `SharwaliTarifa::downloadsoldDocs` and `numerahDocs.blade.php`. Satisfies **AC-17**
9. Add PHPUnit coverage for the scenarios above that need no reader. Tests use the `.env` database, so each test removes its own rows and files, with no `RefreshDatabase`. Then check by hand on an office PC. Satisfies **AC-1** to **AC-21**

## Consequences

**Positive**:
- A customer can be found by any one finger, from three places
- The same person registered twice is noticed at the desk
- No new server software, and staff login is untouched

**Negative / tradeoffs**:
- Every customer's templates reach every office PC that searches, and sit in that helper's memory
- Any signed in staff member can see every customer's finger pictures. The log is the only guard
- Registration and search work only on a Windows PC with a reader and the reinstalled helper
- A changed or lost `APP_KEY` loses every picture and template for good
- One press per finger with no quality score: a weak press that the reader accepts is stored. Staff must look at the picture and redo it
- The first search after a helper restart downloads every template (tens of MB near 2,000 customers)
- Matching runs one template at a time. Past about 100,000 templates it must move to the server

**Neutral**:
- New table `customer_fingerprints`, new folder `storage/app/customer_fingerprints`
- `numerahDocs.blade.php` changes. The Word template and the invoice PDF do not
- `npm run build` is needed only if the new views use Tailwind classes that are not compiled yet
- Customers created inline from the sale form get no fingers step. They show as unfinished

## Follow-up

- [ ] Reinstall the helper on each office PC after step 2
- [ ] Check that Spatie Backup includes `storage/app/customer_fingerprints`, and that the backup destination is trusted
- [ ] Measure a real RealScan-G10 PNG. If it is near 4 MB, check `client_max_body_size` in nginx and `post_max_size` in PHP on the live server, or crop the picture to the finger in the helper
- [ ] Ask a Pashto speaker in the office to confirm the ten finger names and the three reasons
- [ ] Decide later whether finger pictures should be limited to some staff, once roles exist

# 0006. Customer ten finger registration and finger search: rationale

## Context

Customers are found today by name, tazkira, or mobile number. Names repeat and documents can be borrowed, so the office wants each customer tied to their own ten fingers, and wants to find a customer from one finger.

Spec 0005 already put fingerprints into the system for staff login. A Windows helper on each office PC reads the RealScan-G10 or the ZK9500, builds SourceAFIS templates, and matches a live finger against a short list. Laravel has no fingerprint code of its own: PHP cannot talk to the readers and has no matcher. The live site runs on a VPS that staff reach from office PCs.

Three things are new compared with staff login. The list to search is every customer (ten templates each, up to about 20,000 for the 2,000 customers the owner expects), not two templates of one user. Pictures must be kept, which spec 0005 chose not to do. And the people are customers, who did not choose to work here, so their biometric data deserves more care than staff data.

The app has no roles. Every signed in user sees every customer. Tests run against the `.env` database, and a push to `main` migrates production.

## Options considered

### Option 1: Extend the office PC helper, match on the office PC

The helper gets a one press capture that returns a template and a PNG, and keeps a memory cache of all customer templates that the signed in browser tops up from Laravel. Matching runs in the helper.

**Pros**:
- Reuses the helper, the secret, the readers, and SourceAFIS that already work
- Nothing new to install or keep alive on the VPS
- After the first sync a search sends only the rows that changed

**Cons**:
- Every customer's templates travel to, and sit in the memory of, each office PC that searches
- The first search after a helper restart is a large download
- The helper must be reinstalled on every office PC

### Option 2: Match on the server

The helper sends only the live template. A new matcher service on the VPS (SourceAFIS on .NET or Java) holds all templates and answers with the customer.

**Pros**:
- Templates never leave the server
- Search payloads are tiny, and it scales well past 100,000 templates

**Cons**:
- A second runtime and a long running service on the VPS, deployed and watched by a team that today runs only PHP
- A new failure point for every search, and a new step in `deploy.sh`

### Option 3: Send all templates with every search

The simplest change: the browser fetches every customer template and posts the lot to the helper for each search, as login does with two templates.

**Pros**:
- Almost no new helper code
- No cache to keep correct

**Cons**:
- At 2,000 customers that is tens of MB, decrypted and sent on every single search
- Gets slower with every new customer, inside the volume the owner already expects

## Rationale

The office is one small team with one PHP server and helpers already on its PCs. Option 2 is the cleanest for privacy, but it adds a service nobody there can debug at night, for a volume (under 2,000 customers) that a desk PC handles in about a second. Option 3 fails inside that same volume because of payload size, not matching speed. Option 1 keeps the moving parts the team already owns and fixes the payload problem with a cache whose rule is simple: Laravel sends the full list of valid ids each time, so the helper drops anything not in it, and rows newer than its last sync replace what it holds. If the customer count passes roughly 10,000, Option 2 becomes the right move, and the stored templates carry over unchanged.

Decisions I made for you, each with the runner up:
- **Plain POST routes for saving, not Livewire calls.** A picture can be a few MB, and a controller is easier to test. Runner up: a Livewire method like `FingerprintForm::save`.
- **The helper does not sign capture or match results.** The staff member is already signed in and may open any customer anyway, so a forged result gains nothing. Runner up: HMAC as in login.
- **One fixed file per finger, overwritten on redo.** The route sends `no-store`, so a stale picture cannot be shown. Runner up: a random file name per capture.
- **A temp file for the PDF thumb.** It mirrors how the Word download already handles files in `storage/app/tmp`. Runner up: an inline base64 image in the Blade view.
- **Viewing pictures is logged once per details page open,** not per picture. Runner up: no view log.
- **"Create and create another" does not go to the fingers step.** Staff who pick it are entering a batch. Those customers show as unfinished.
- **No count column on `customers`.** The badge counts rows. Runner up: a stored `fingers_done` flag, worth it only if the list becomes slow.

One point where your answers differ from my advice, so you accept it knowingly: all staff can see the pictures, and either reader may be used. Pictures from the two readers will differ in size and look. Both are workable. Both are noted under Consequences.

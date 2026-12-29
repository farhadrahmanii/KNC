# 0005. Fingerprint login on the admin sign in page

**Date**: 2026-12-28
**Status**: In Progress

## Summary

Changed 2026-12-28 by the product owner: finger and password are both required. Staff sign in at `/admin/login` with email and password, then place an enrolled finger on the ZK9500 or the RealScan-G10. A small Windows helper on the office PC talks to the reader, because the browser cannot. Changed 2026-12-29: the helper matches with SourceAFIS, so a finger enrolled on one reader is meant to work on the other. Fingers enrolled before that date must be enrolled again. Each staff member enrolls up to two fingers on their profile after a password login. Changed again 2026-12-29 by the product owner: this applies on the live HTTPS site too, so enrolled staff can sign in only on a PC with a reader and the helper. Password alone still works for staff with no enrolled finger.

## Requirements

**User stories**:
- As a staff member at an office PC, I want my finger checked after my password so that a stolen password is not enough to sign in.
- As a staff member, I want password login to work before I enroll a finger so that I can sign in and enroll one.
- As a staff member, I want to enroll my own fingers on my profile so that fingerprint login can recognise me.

**Acceptance criteria**:
- **AC-1**: `/admin/login` still shows email and password. It also shows a short Pashto status line, and a retry button once the finger step has started.
- **AC-2**: On an office PC with the helper running, the reader plugged in, and at least one enrolled finger, a correct password followed by a matching finger signs that staff member in and opens `/admin`. Neither one alone does.
- **AC-3**: The finger is compared only with the staff member whose password was just accepted. That step expires after 5 minutes.
- **AC-4**: Password alone signs in only staff with no enrolled finger, or when fingerprint is off (no secret).
- **AC-5**: When the helper or reader is missing, staff with an enrolled finger cannot sign in on the local site, and a short Pashto note says why.
- **AC-6**: When the finger does not match that staff member, a Pashto error stays on the login page and they may try again.
- **AC-7**: A signed in staff member can enroll or replace slot 1 and slot 2 on `/admin/my-profile`. Each enroll or replace asks for three presses of the same finger and stores the SourceAFIS template of the press that agrees best with the other two.
- **AC-8**: A staff member may enroll or replace only their own two slots. A guest cannot enroll.
- **AC-9**: Each user has at most two fingerprint rows, one per slot. Re enroll of a slot replaces that row. Deleting a user deletes that user's fingerprint rows.
- **AC-10**: Laravel accepts a fingerprint login only when the helper signature matches `FINGERPRINT_HELPER_SECRET`. A browser post of a bare user id is refused.
- **AC-11**: Templates are sent only after a correct password, and only for that staff member. The response has user id, slot, and template only.
- **AC-12**: Fingerprint login, failed match, enroll, and replace are written to the activity log. The template is not written.
- **AC-13**: Fingerprint login uses the same throttle as password login.
- **AC-14**: The helper listens only on `http://127.0.0.1:17890` and allows only this app's origins, such as `http://knc.test`.
- **AC-15**: Fingerprint login works the same on the local HTTP admin and the HTTPS live site, `https://omarzaymis.com`. Browsers let an HTTPS page call `http://127.0.0.1`.
- **AC-16**: Labels and notes on the login page and profile enrollment are in Pashto.

## Decision

**Chosen option**: Option 1: Local C# helper, match on the office PC

A Windows helper talks to the ZK9500 or the RealScan-G10, and uses the RealScan when both are plugged in. The login page fetches templates, asks the helper to identify the finger, then posts a signed match to Laravel.

**Implementation skills**: `testing-php` (`filamentphp/filament`, `.agents/skills/testing-php/`) · `designing-php-apis` (`filamentphp/filament`, `.agents/skills/designing-php-apis/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

`users` (unchanged):
- `id`, `name`, `email`, `password`

`user_fingerprints` (new):
- `id`: primary key
- `user_id`: required FK to `users.id`, cascade delete
- `slot`: required unsigned tiny integer, `1` or `2`
- `template`: required text, SourceAFIS template as base64, encrypted at rest with `APP_KEY`
- `created_at`, `updated_at`
- Unique on (`user_id`, `slot`)

`users` has many `user_fingerprints`, 0 to 2 rows.

**State transitions**:
- A slot is empty, then enrolled, then replaced. Replace overwrites the same row.
- A login attempt is idle, waiting for a finger, matched, or failed. Failed returns to idle with password still available.

**API surface**:

| Surface | Method | Key inputs | Key outputs | Auth | Key errors |
|---|---|---|---|---|---|
| `/admin/login` | GET | none | email, password, fingerprint button, Pashto status | guest | none |
| `/fingerprint/challenge` | POST | none | nonce, expiry | guest, throttled | 429 |
| `/fingerprint/templates` | GET | none | list of `user_id`, `slot`, `template` | guest, throttled | 429 |
| Helper `/health` | GET | none | reader present, helper ready | local helper | helper down |
| Helper `/identify` | POST | templates, nonce | `user_id`, `slot`, `nonce`, `signature` or no match | local helper | no reader, no match, timeout |
| Helper `/enroll` | POST | press (1 to 3) | template or press count | local helper, called from signed in profile | no reader, poor quality, timeout |
| `/fingerprint/login` | POST | `user_id`, `slot`, `nonce`, `signature` | Filament session, redirect `/admin` | guest, throttled | bad signature, expired nonce, unknown user, 429 |
| `/admin/my-profile` enroll | Livewire | slot, template | saved row, Pashto notice | signed in owner | other user's slot, bad slot, helper down |
| Activity log | write | event, user id when known | log row without template | system | none |

**Value sourcing**:

| Action | Value produced / displayed | Source |
|---|---|---|
| Login page password form | email and password fields | existing Filament login |
| Login page fingerprint status | Pashto ready, wait, fail, or unavailable text | helper `/health`, then `/identify` result, or helper down rule in AC-5 |
| Challenge | nonce | random value stored in cache with TTL 120 seconds |
| Challenge | expiry | now plus 120 seconds, `Asia/Kabul` |
| Template fetch | `user_id` | `user_fingerprints.user_id` |
| Template fetch | `slot` | `user_fingerprints.slot` |
| Template fetch | `template` | `user_fingerprints.template` |
| Identify | matched `user_id` and `slot` | helper 1:N match of live finger against fetched templates, SourceAFIS score of 40 or more |
| Identify | `signature` | HMAC SHA256 of `user_id`, `slot`, `nonce`, and the matched `template`, joined with a pipe character, with `FINGERPRINT_HELPER_SECRET`. Laravel recomputes it from the stored template, so a match on a swapped template is refused |
| Fingerprint login | session user | `users.id` equal to signed `user_id`, after signature and nonce checks |
| Fingerprint login | redirect | `/admin` |
| Profile slots | slot 1 and slot 2 state | `user_fingerprints` rows for `auth()->id()` |
| Enroll | stored `user_id` | `auth()->id()` |
| Enroll | stored `slot` | profile slot the staff member chose, 1 or 2 |
| Enroll | stored `template` | helper `/enroll` template after three presses |
| Enroll | timestamps | Laravel `created_at` / `updated_at` |
| Activity log actor | user id | matched user on login success, `auth()->id()` on enroll, empty on failed match |
| Activity log event | event name | `fingerprint_login`, `fingerprint_login_failed`, `fingerprint_enroll`, `fingerprint_replace` |
| Helper CORS origin | allowed origin | `APP_URL` |
| Helper listen address | host and port | `FINGERPRINT_HELPER_URL`, default `http://127.0.0.1:17890` |
| Unavailable note | show or hide fingerprint action | no secret, or helper `/health` fails, or reader count is 0 |
| Throttle key | login throttle | same limiter Filament password login already uses, plus the client IP |

**Key invariants**:
- A user has at most two fingerprint rows.
- Slot is only 1 or 2.
- Templates are stored, fingerprint images are not.
- Laravel never trusts an unsigned user id from the browser.
- The helper binds to `127.0.0.1` only.
- With a secret set, fingerprint rules are the same over HTTP and HTTPS.
- On the local site, a password alone never signs in a staff member who has an enrolled finger.

**Security model**:
- Guests may open `/admin/login`. Templates, the challenge, and the signed login need a correct password first, held in the session.
- Only the signed in owner may enroll or replace their slots.
- Templates are biometric data. A visitor without a correct password gets no templates. Logs never store templates. The database and its backups hold them encrypted.
- The shared secret lives in `.env` on the Laravel host and in the helper config on the office PC. It is not committed.
- Compliance: biometric templates identify staff. Treat them as sensitive staff data.

**Configuration required**:
- `FINGERPRINT_HELPER_URL`: local helper base URL, default `http://127.0.0.1:17890`
- `FINGERPRINT_HELPER_SECRET`: shared HMAC secret for signed matches
- Helper config on the office PC: same secret, listen URL, allowed origin from `APP_URL`

**Critical test scenarios**:
- Happy path: enrolled staff place a finger on the local HTTP login, helper matches, Laravel accepts the signature, `/admin` opens, verifies **AC-2**, **AC-3**, **AC-10**
- Helper stopped: staff with an enrolled finger stay signed out, Pashto unavailable note shows, verifies **AC-4**, **AC-5**
- Failed match: a finger that is not theirs shows a Pashto error and they stay signed out, verifies **AC-6**
- Enroll: signed in staff enroll slot 1 with three presses on `/admin/my-profile`, verifies **AC-7**, **AC-8**, **AC-9**
- Auth: guest cannot enroll; unsigned login post is refused, verifies **AC-8**, **AC-10**
- HTTPS: enrolled staff need password and finger on the live HTTPS site, verifies **AC-15**

## Build plan

Skateboard: ship the thinnest usable whole first. Enrollment and login both need the table and the helper, so those land before polish.

1. [x] Add the `user_fingerprints` migration, model, and `users` relation. Safe on live data: new table only. Satisfies **AC-9**
2. [x] Add `FINGERPRINT_HELPER_URL` and `FINGERPRINT_HELPER_SECRET` to `.env.example` with empty secret. Satisfies **AC-10**, **AC-14**
3. [x] Build the C# helper: `/health`, `/identify`, `/enroll`, localhost bind, CORS for `APP_URL`, HMAC sign, Windows startup. Satisfies **AC-2**, **AC-7**, **AC-14**
4. [x] Add challenge, template fetch, and signed fingerprint login routes. Start the Filament session on success. Satisfies **AC-2**, **AC-3**, **AC-10**, **AC-11**, **AC-13**
5. [x] Customize `/admin/login` with the fingerprint button, Pashto status, password fallback, and unavailable note. Satisfies **AC-1**, **AC-4**, **AC-5**, **AC-6**, **AC-15**, **AC-16**
6. [x] Add slot 1 and slot 2 enroll and replace on `/admin/my-profile`, owner only, three presses. Satisfies **AC-7**, **AC-8**, **AC-9**, **AC-16**
7. [x] Write activity log events without templates. Satisfies **AC-12**
8. [x] Add PHPUnit coverage for signature checks, guest template shape, owner only enroll, and password login still present. Satisfies **AC-8**, **AC-10**, **AC-11**, **AC-4**

## Consequences

**Positive**:
- Office staff can sign in with a finger on the local admin
- A stolen password alone does not open an enrolled account on the local site

**Negative / tradeoffs**:
- Each office PC needs the ZK driver, the RealScan Basic SDK if it uses a RealScan-G10, the helper, and the secret
- If the reader or helper breaks, enrolled staff cannot sign in locally until it is fixed or the secret is emptied
- Enrolled staff cannot sign in from a phone or a PC without a reader
- A local helper is a new process to install and keep running

**Neutral**:
- New table `user_fingerprints`
- New C# helper in the repo, plus a Windows startup step
- `npm run build` only if the login or profile view adds new Tailwind classes that are not already compiled

## Follow-up

- [ ] Install the helper and secret on each office PC that has a reader
- [x] Template fetch now needs a correct password first
- [x] HTTPS live login uses the same local helper, no HTTPS helper needed
- [ ] Record installed skills `testing-php` and `designing-php-apis` in `AGENTS.md` if they should load on later work
- [ ] Laravel Boost installed `review-boost`, and `filamentphp/filament` installed nine repo skills, not the search names `laravel-best-practices` and `filament-development`
- [ ] MCP servers were skipped for this feature

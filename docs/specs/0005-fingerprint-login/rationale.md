# 0005. Fingerprint login on the admin sign in page

## Context

Staff sign in at `/admin/login` with email and password. A ZK9500 USB reader is now installed on this Windows PC, and the ZKFinger Standard Driver 5.3.0.33 can see one device. The browser cannot open that reader. The live site runs on Linux, so Laravel on the server cannot load `libzkfp.dll`. Matching has to happen on the office PC that has the reader.

The office wants a faster desk sign in. Password must stay, because the reader is not on every computer, and the HTTPS live site was assumed unable to call a plain HTTP helper on localhost. That was wrong: browsers allow `http://127.0.0.1`, so the live site uses the helper too since 2026-12-29.

This feature stores biometric templates. Those templates can identify a person. They must not include names or emails on the guest login fetch, and they must never be written to the activity log.

## Options considered

### Option 1: Local C# helper, match on the office PC

A small Windows helper listens on `http://127.0.0.1:17890`, talks to the ZK SDK, and matches a live finger against templates the login page fetched from Laravel. Laravel accepts a signed match and starts the Filament session.

**Pros**:
- Works with the SDK that is already installed
- Matching stays on Windows, where `libzkfp.dll` exists
- Password login stays unchanged

**Cons**:
- Each office PC needs the helper, the driver, and the shared secret
- Fingerprint login is limited to the local HTTP admin

### Option 2: PHP on Herd loads the ZK DLL

Laravel on this Windows PC would call `libzkfp.dll` through FFI.

**Pros**:
- One language with the rest of the app

**Cons**:
- The live Linux server cannot load that DLL
- A web request is a poor place to wait on a USB reader

### Option 3: Old ZK ActiveX control

The login page would embed the SDK ActiveX control.

**Pros**:
- No separate helper process

**Cons**:
- ActiveX needs Internet Explorer mode
- Current browsers will not run it

## Rationale

Option 1 is the only path that uses the installed reader, keeps matching on Windows, and still lets password login work on the live HTTPS site. Option 2 ties fingerprint login to this Herd PC and breaks on production. Option 3 does not run in the browsers staff use.

The engineer chose to let a guest login page fetch templates and pass them to the helper. That is simpler than a second helper to server channel. The cost is that anyone who can open `/admin/login` can download the template list. The list carries user id, slot, and template only. A stolen template still cannot sign in unless the helper signs the match with `FINGERPRINT_HELPER_SECRET`.

> Premise note: sending every enrolled template to a guest page exposes biometric data. A safer later step is for the helper to fetch templates with the shared secret. This spec follows the chosen guest fetch for the first build.

## References

Omitted. References were not requested.

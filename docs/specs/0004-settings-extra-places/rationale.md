# 0004. Add extra districts and villages from settings

Decision history for spec 0004. The build spec is in [index.md](index.md).

## Context

The customer form asks for ولایت, then ولسوالی, then کلی. Those three lists come from `database/data/afghanistan-places.json` through `App\Support\AfghanistanPlaces`. The same lists feed the responsable section and the create customer popup on a sale, all through `CustomersResource::placeSelect`.

The lists are read only from that file. If a district or village is missing, staff cannot add it from the panel. A saved customer can still show an old name that is not in the file, because `placeSelect` puts the current value back into the options.

Customer rows store `province`, `district`, `village`, and the matching `responsable_` fields as text. Printed sale documents read those text values. There is no places table today.

The settings hub already holds backups, the activity log, and footer settings. Any signed in staff member can open those screens. The panel has no role split.

A push to `main` migrates production. A schema change must be safe on live customer rows.

## Options considered

### Option 1: Extra places table, file stays the base

Keep the JSON file as the base list. Store names staff add in a new `extra_places` table. Merge the two by name when a form or the settings page loads a list.

**Pros**:
- Live customer text stays valid. The file of thousands of villages is not rewritten.
- A new table survives deploy. Listing extras is a simple query.
- The existing `placeSelect` path can keep working once `AfghanistanPlaces` merges the extras.

**Cons**:
- Two sources must be merged on every list load.
- A name lives as text in two places, the file and the table, so duplicate checks must look at both.

### Option 2: Spatie settings JSON

Save the extra names in a Spatie settings group, like the footer.

**Pros**:
- No new table. Settings pages already exist.

**Cons**:
- A growing list of places is a poor fit for a settings blob.
- Duplicate checks and parent filters become hand written array work.

### Option 3: Write new names into the JSON file

On save, append the district or village into `afghanistan-places.json`.

**Pros**:
- One source. `AfghanistanPlaces` could stay almost as it is.

**Cons**:
- Production deploys replace files. A name written on the server can vanish on the next release.
- Concurrent writes can corrupt the file.

### Option 4: Move every place into database tables

Copy the whole file into tables, then add new names there. Optionally change customers to store place ids.

**Pros**:
- One store. Rename and delete would be easier later.

**Cons**:
- A large data copy on live. Customer text and printed documents would need a matching change.
- Far more than adding a missing name.

## Rationale

The gap is small: a missing name cannot be added, and the lists already cascade by parent name. The file is large, already in production, and read on every customer form. Rewriting it on the server would fight deploys. Moving every place into tables would touch live customer text and the printed documents for no gain on this request.

An extra table keeps added names on the database, which production already backs up. Merging on read is enough because the extras list will stay small. Querying on each list load avoids a cache with no measured speed problem.

The engineer chose add only, districts and villages only, and settings rather than typing on the customer form. That keeps old customer text stable and matches the settings hub they already use.

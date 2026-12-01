# 0001. Store the sidebar plot counts

Decision history for spec 0001. The build spec is in [index.md](index.md).

## Context

> ⚠️ Premise note: No click on the live server was timed. The two sidebar counts are real work on every screen, and that is the work you asked to remove. If the wait you feel is the destination list, the home charts, or the server itself, this change will not make moving feel fast. Ship this, then try one move. The home screen and the daily lists are the next features if it is still slow.

Staff move between screens in the signed in back office. On every screen, the sidebar counts how many plots are sold and how many are not. Each count asks the database before the page is shown. The office size is unknown, so the target is the live server as it is today: a daily screen within a couple of seconds.

This decision covers only those two numbers. The home charts, the rows inside a list, opening or saving the rest of a form, printed documents, and making import itself faster are other features.

A push to main runs migrations on the live server. A schema change is a production change. The two numbers must keep the meaning they have today. Archived plots stay out of both. A plot with more than one sale counts once. A missing number must not stop the page. Leaving this undecided means every click keeps paying for both counts.

## Options considered

### Option 1: The cache the app already has

Store the two numbers in the existing cache. Rebuild them when the data changes, and when the pair is missing. No new table.

**Pros**:
- No migration on the live server.
- A normal page reads two numbers instead of counting plots.

**Cons**:
- Clearing the cache forgets the numbers. The next page builds them once and can be slow.
- The pair can be missing, so the screen needs a rule for that.

### Option 2: The settings store used for the footer

Store the two numbers beside the other office settings.

**Pros**:
- The numbers survive a cache clear.
- The project already has a settings pattern.

**Cons**:
- Needs a settings migration on the live server.
- Settings are a poor home for numbers that change on every sale.

### Option 3: A new one row record

Add a table that holds only the sold count and the unsold count.

**Pros**:
- The numbers survive a cache clear.
- The record is obvious to find.

**Cons**:
- A new table and a migration, for two integers, on the live server.
- More structure than the problem needs.

### Option 4: A sold or free flag on each plot

Store the answer on the plot, and add the flags up for the sidebar.

**Pros**:
- Later list screens could share the same flag.

**Cons**:
- Changes the plot table and needs a backfill of live plots.
- The flag can drift from the real sales. That is a larger change than this feature.

## Rationale

You asked for a faster move between screens, with the two counts still honest, and with no new table. The cache is already on the database store, and the lock table for it already exists. A settings row or a counter table would survive a cache clear, and that is the best argument for them. It is not worth a live migration for two integers that can be rebuilt from the plots.

A flag on each plot looks helpful for later, and it is the wrong size here. It touches live plot rows, and it can disagree with the sales. The home screen and the lists are separate features. This spec does not try to speed them up.

The pair is rebuilt from the plots, not by adding and subtracting. Adding and subtracting drifts. A full recount on a save is cheap next to counting on every click, and it stays true when one sale is deleted but another sale remains. The office size is unknown. If a save becomes slow because the recount is heavy, that is a later decision, not this one.

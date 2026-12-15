# Summary

This specification introduces role based access control for plot stages and dynamic dashboard counts for stage categories. It allows assigned stage owners to view and manage only their own plots while providing a clear overview of the inventory across stages and categories.

# Requirements

- **AC-1**: Staff assigned to a stage can only view and manage plots within that stage.
- **AC-2**: Dashboard displays total plots per stage.
- **AC-3**: Dashboard displays counts for each plot category (HD, MD, LD, etc.) filtered by the currently selected stage.
- **AC-4**: Admin users can assign a specific staff user or role to a stage.

# Decision

- **Design**: Implement a `stage_owner_id` (or role-based) filter on the `Numeraha` resource.
- **Scope**: Plot list and dashboard widgets will respect this ownership restriction.

**Implementation skills**: 
- `develop` (skills/develop)
- `check` (skills/check)

# Build plan

1. Add `owner_id` to `stages` table, satisfies AC-4.
2. Implement scope restriction in `NumerahaResource::getEloquentQuery`, satisfies AC-1.
3. Update `PlotCounts` widget to handle per-stage category counts, satisfies AC-2 and AC-3.

# Consequences

- Staff can focus only on their assigned stage plots.
- Reduces accidental modification of plots across different stages.

# Follow-up

- Design role-based management for stage owners.

# Rationale
Reasoning and options: see [rationale.md](rationale.md).

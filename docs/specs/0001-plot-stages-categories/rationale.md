# Rationale and Decision Record

## Context

The system currently lists all plots across 5 stages with broad filters. Certain stages are managed by different companies or teams. A mechanism is needed to restrict visibility and management per stage while displaying detailed category and stage counts.

## Options considered

1. **Global visibility with status filters**: Simplest, but lacks security and role separation for different management teams.
2. **Role-based stage ownership**: Assigns specific users or companies to manage distinct stages. Provides clean separation and targeted dashboards. (Chosen)

## Rationale

Assigning ownership at the stage level and filtering the plot queries ensures each team works only within their designated stage while maintaining high-level visibility for administrators.

## References

- AGENTS.md project instructions.
- Existing `NumerahaResource` query scopes.

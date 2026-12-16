# Triage Labels

The skills speak in terms of five canonical triage roles. This file maps those roles to the actual label strings used in this repo's issue tracker.

| Label in mattpocock/skills | Label in our tracker | Meaning                                  |
| -------------------------- | -------------------- | ---------------------------------------- |
| `needs-triage`             | `needs-triage`       | Maintainer needs to evaluate this issue  |
| `needs-info`               | `needs-info`         | Waiting on reporter for more information |
| `ready-for-agent`          | `ready-for-agent`    | Fully specified, ready for an AFK agent  |
| `ready-for-human`          | `ready-for-human`    | Requires human implementation            |
| `wontfix`                  | `wontfix`            | Will not be actioned                     |

When a skill mentions a role (e.g. "apply the AFK-ready triage label"), use the corresponding label string from this table.

## Additional labels

- **`prd`** — applied to issues that are product requirement docs (output of `/to-prd`), not implementation tickets. Lets PRDs stand out from regular work items in lists. Apply via `gh issue edit <number> --add-label prd` when publishing a PRD.

## Milestones

Every open issue belongs to one milestone, which says which stage it must land before. The stages and Versions come from [ADR-0035](../adr/0035-beta-and-cutover.md) and [ADR-0042](../adr/0042-releases-versions-and-feature-flags.md).

| Milestone         | Holds                                                                    |
| ----------------- | ------------------------------------------------------------------------ |
| `Beta (0.1.0)`    | Work that must land before Testers move to Beta, including v1 parity.    |
| `Cutover (1.0.0)` | Work that must land before the domain switch makes v2 the live app.      |
| `Post-cutover`    | Net new requests held until after Cutover.                               |

- A milestone says when an issue is needed, not whether it is ready. `ready-for-agent` still decides what gets built.
- Don't apply `ready-for-agent` to a `Post-cutover` issue unless the maintainer asks. When one is built, it ships behind a **Feature flag** (ADR-0042).
- Set a milestone with `gh issue edit <number> --milestone "<title>"`.

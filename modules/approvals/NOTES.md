# Approval matrix — port notes

Ported from the reference build's approval matrix, branch approvals desk, its report and the branch-rights delegation layer
(logic only, no data).

What changed in the port:
- Steps name a **role** (the reference build named a permission checked by its own authorize() layer, which WorkNest does not have).
- Delegations live inside this module and open approval steps only — no other screen or data. They may name any approving role
  except Super Admin.
- Branches are branch ids; money is in minor units.
- Tables come from a migration (0061), not created on first use.
- "Held" requests are gone: a request opens only when a rule matches; the report shows requests whose step has no eligible approver.
- A returned / rejected request reopens as a new round when its module sends the record again.
- Settings (matrix keepers, oversight roles, escalation bands / target, weekly summary day and hour) are module settings with
  neutral defaults.

Wired: vendor bills (gates "check"), expense claims (gates "audit"; branch = the one branch every line names, else none).
Not ported: the reference build's petty-cash / day-book and stationery hooks (no such vertical here yet).

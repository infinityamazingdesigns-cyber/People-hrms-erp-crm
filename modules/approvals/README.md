# Approval matrix

Route a transaction from another module through approver steps chosen by its kind, branch and amount.

- **Matrix** (matrix keepers, default Super Admin and CEO): a rule names the kind (vendor bill, expense claim), a branch or every
  branch, an amount band and up to five steps, each an approving role. A branch rule beats an every-branch rule; then the narrower
  band wins. Rules are switched off with a reason, never deleted.
- **Dormant until used:** with no matching rule, a module works exactly as before. When a rule matches, the record waits here and
  its own first step (vendor bill check, claim audit) opens only once every step here has approved it.
- **Who approves a step:** anyone holding that role whose branch scope covers the record (Super Admin / CEO or no ticked branches =
  every branch), or a login given a **delegation** for that role and branch, time-boxed and within an optional amount limit. The
  person who raised it never approves it; one person never approves two steps of one request.
- **Returned or rejected:** the record goes back to its module; sent again, it starts a fresh round under the rule in force then.
- **Reminders** to the current approvers after 2, 5 and 9 days; **escalation** (off until switched on) to oversight and / or the
  next step; a **weekly summary** each person asks for. `tools/appr_tick.php`, hourly.
- **Report:** waiting, overdue, no eligible approver, aging, by branch and approver, decided with turnaround, CSV; full trail per request.

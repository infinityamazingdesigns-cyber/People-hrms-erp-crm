# HR worklist & Employee 360 — porting notes

## Ported
- One list of what is missing or due across people's records: certificates ended or ending, bank / tax / fund numbers,
  nominee for fund members, emergency contact, blood group, insurance card, changes waiting for HR, personal details not
  complete. Most urgent first, tiles by heading (each person once), branch filter, CSV, insurance to renew on top.
- One read-only overview of a person: who they are, then a card per module with counts and dates, each linking to its screen.

## Changed
- Nothing is stored and nothing is recalculated: every check and card is read through its own module's functions, only when
  that module is on **and** open to the login under that module's own rule. The page itself gives no new right.
- A detail the person has already sent and that waits for HR is not also listed as missing.
- "In the provident fund" is asked only where the country rules have one, and only as yes / no — never an amount.
- Notes, ratings and reasons never appear; conduct shows issued cases as a count.

## Became settings
- Which checks are shown. Who uses it: the module's roles on Admin → Modules.

## Left out
- Insurance cover per dependant: cover is kept per person here, so there is nothing to compare the family list with yet.
- A skills card (joins when the skill matrix is ported); reminders to the person from the list.

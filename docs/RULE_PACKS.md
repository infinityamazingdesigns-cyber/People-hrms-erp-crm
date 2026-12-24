# Statutory rule packs

Country and state rules live in rule packs, never inside module code. A pack is chosen by `org('country')`; state-level
rules by each branch's `state`.

Layout (blocked from the web by `.htaccess`):
```
rulepacks/<COUNTRY>/pack.php      // returns ['label', 'fn', 'defaults']; fn = statutory function
```
`fn(array $earned, float $fullGross, array $emp, array $rules, string $state, string $ym)` returns
`['emp' => [label => amount], 'er' => [label => amount], 'notes' => [...]]`. Defaults are merged into the payroll rules,
which the Super Admin / CEO change on Payroll → Rules from a month (`pay_rule`). State slabs (professional tax) are
entered there per state — none are assumed. Built so far: `IN` (provident fund, state insurance, professional tax)
and `XX` (no statutory rules). Labour welfare fund, bonus, gratuity, minimum wages and TDS projection come next.
A pack may also carry `returns` (statutory files made from a locked month) and `statutory` (schemes, the payslip
lines that make each scheme, which go by state, and national links / due dates / registrations seeded once for the
Statutory compliance module). Each rule has an effective month, so a confirmed payroll month is never recalculated with newer rules.

## India (IN) — first pack, ported from the reference build
Provident fund (employee / employer shares, wage ceiling, pension split, admin and insurance charges), state
insurance (eligibility ceiling, both shares, contribution periods), professional tax by state (monthly, half-yearly
and yearly states), labour welfare fund, statutory bonus, gratuity estimate, minimum wage floors by skill / zone,
income-tax deduction at source with regime choice, leave encashment. Figures are settings the Super Admin confirms,
with the source and effective month shown.

## Sales tax (quotations and orders)
A pack may carry `sales_tax`: `label`, `fn($sellerRegion, $placeRegion)` → the parts a line's tax splits into
(`[['CGST', .5], ['SGST', .5]]` or `[['IGST', 1]]` in India), `words($amount, $major, $minor)` for the amount in words,
and `regions` (code => name) + `aliases` to read a state from an address. No `sales_tax` = one "Tax" line.

## Nomination wording
A pack may carry `nomination` (`heading`, `declaration`): the words printed on the Family & nominations declaration until the
organisation types its own under Settings.

## Others
UAE (gratuity, WPS file), UK (PAYE / NI placeholders), US (placeholders). `XX` = no statutory rules (pay as entered).

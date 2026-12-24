# Family & nominations — porting notes

## Ported
- Family members (name, relation, date of birth, dependent, lives with them / where) and nominees (relation, date of birth,
  share, guardian, phone, address) per person. A nominee under age needs a guardian; shares add up to exactly 100.
- A declaration to print and sign, filled in or blank.
- Each person sees their own record only and confirms it; a change by HR asks them again.
- Who is still missing: nothing on file, no nominee, not confirmed; CSV with counts and status, never names of relatives.

## Changed
- Every save is a new version (newest counts, earlier ones stay readable) instead of one row changed in place.
- The person can answer "something is wrong", with a note; it goes to the people who keep the record and to their home page.
- Up to the number of nominees in settings, not two. Two people saving at once never overwrite each other.
- The first form is filled in from My profile (spouse, nominee) for HR to check; nothing is saved by itself.

## Became settings
- Roles that keep the records (they also need the personal data class), relations, most nominees, the age that needs a
  guardian, the printed heading and declaration. India's wording comes from the rule pack (`nomination`); others are neutral.

## Left out
- Insurance cover per dependant and its "to review" list; the to-do flag for provident fund members without a nominee
  (joins the HR worklist). One set of nominees covers all schemes; separate nominees per scheme are not kept.

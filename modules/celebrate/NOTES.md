# Celebration cards — porting notes

Ported 2026-12-15 from the reference build's birthday card / Celebration Studio (`bday_card.php`, `lib/celebration.php`,
`assets/cs_core.js`, `greet.php`, `celebrate.php`). Logic only, no data. Rules in `lib/celebrate.php`, drawing in
`assets/celebrate.js`, tables in `db/migrations/0067_celebrate.sql`.

## Ported
- **Coming up:** birthdays (from date of birth) and work anniversaries (from date of joining, one full year or more) in
  the next n days, soonest first; 29 Feb falls on 28 Feb in other years. Birthdays never show a year or an age.
- **Card studio:** occasion (birthday, work anniversary, other with a title), design (6), opening (5), effect (confetti,
  balloons, sparkles, none), message with {first} / {years} and ready wordings, signed-by line, live preview.
  The card is drawn on a canvas in the browser and downloaded as a picture there — nothing is uploaded or kept.
  The traditional birthday tune (public domain) is played with Web Audio on a click. Reduced motion = still card.
- One live card per person + occasion + year; archive with a reason (frees it).
- **Private links:** random token, only its SHA-256 kept, ends after `link_days`, withdrawn any time, views counted
  (never who); the public page (`greet.php`) is throttled on bad links, not indexed, not framed, no referrer.
- **Wishes:** colleagues write one wish per card while wishes are open (until `wish_days` after the day), never on a
  card about themselves, at most 20 a day; a flagged word (setting) waits for HR; HR shows / hides. Up to 12 shown wishes
  appear on the shared card with the writer's first name only.
- Home "Waiting for you": celebrations today without a card (studio roles).

## Not ported / changed
- Photos, own music, signature drawing, video / GIF export, approval of cards, reminders by notice, AI wording and the
  multi-language wording are not ported — the picture download and the link cover sharing.
- Branch scope follows the login's ticked branches (Super Admin / CEO every branch).

# Request desk — porting notes

## Ported
- Own requests (`mine.php`): category and topic, words, urgency, files, confidential; number per year; five plain states;
  reply, confirm, reopen within some days, cancel, rate. A topic that has its own screen sends the person there.
- The desk (`index.php`): list with filters, one request with its history, give to someone, move, team notes, answer,
  not accept (with the reason), pass to another team, priority. The handler never closes a request.
- Confidential requests (handler, team leads, HR desk), salary ones (only people who may see pay), referral to HR (HR desk
  only). Nobody handles a request about themselves.
- Targets in working hours; the clock stops while the person or an approval is awaited; steps when late: handler, leads, HR
  desk, management. An answer nobody replies to is asked about, then closed.
- Saved answers, linked requests, reports with CSV (a team lead sees only their teams).

## Changed
- Two stages of late steps became one list per round, each sent once; a pause of the job sends one notice, not several.
- A person in a team opens the desk without a module role; the module roles are the HR desk.
- Workplace concerns are always confidential.

## Became settings
- HR desk roles, who may raise for someone else, who is told of a very late request (Super Admin); office hours, targets per
  priority, days to close and to reopen; teams, members, leads, categories and topics.

## Left out
- Hindi and Gujarati wording, country-specific categories.

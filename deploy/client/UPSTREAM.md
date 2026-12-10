# Taking updates from the master

{{NAME}} was made from the WorkNest HR master ({{VER}}, commit {{COMMIT}}; see `client.json`). The code is the master's;
only `config/product.php`, `README.md`, `CLIENT.md`, `client.json` and this file are this project's own.

## Pull an update
```
git remote add master <master repository URL>     # once
git fetch master
git merge master/main      # keep ours for: config/product.php README.md CLIENT.md client.json docs/UPSTREAM.md
php tests/run.php && python3 tools/guard.py
```
New database migrations run by themselves on the first page opened after deploying. Take a backup first
(`deploy/backup.sh`).

## Rules for changes made only here
- No organisation data or secrets in Git (names, codes, salaries, tax / bank numbers, config.php, .env).
- An organisation's own rules are settings in the product, not code. A change that every organisation needs goes to the
  master first, then comes here by the merge above.

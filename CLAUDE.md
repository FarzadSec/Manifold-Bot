# Manifold Bot: working rules

Manifold Bot is a fork of Mirza Bot (`upstream-main` follows `mahdiMGF2/mirzabot`). Keep
merges from upstream cheap:

- New code goes in `manifold/`, `panels/Api/manifold.php`, `panels/Drivers/Manifold.php`
  and `db/tables/manifold_*.php`. Edits to upstream files are small hooks that call into
  that code; each is marked with a "Manifold Bot:" comment.
- Customer texts are changed in `manifold/lang/fa.texts.php` (generated: keep the
  placeholders of the text a value replaces), Manifold texts in `manifold/lang/fa.php` and
  `manifold/lang/en.php`. `lang/*.php` stays as upstream ships it.
- Never change a text that the bot stores in its database (`common.labels.*`,
  `users.customSellVolume.*`): invoices compare against it.
- A new table must also be listed in `db/tables.php`; schema changes only add, never drop.
- The Manifold API is called only through `ManifoldApi`; every driver operation applies
  to all accounts of a service (`ManifoldBundle`).
- Run `php tests/run.php` and lint the PHP files before pushing; CI does both and checks
  `install.sh` with `bash -n`.

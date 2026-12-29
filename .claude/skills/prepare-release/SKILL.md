---
name: prepare-release
description: Interactively walks through this plugin's pre-release checklist - runs all_tests, checks release metadata (WordPress core version, plugin header consistency), applies fixes with confirmation, regenerates the translation template and de/es/fr, README.txt / hooks-and-filters.md. Use when the user asks to prepare, cut, or check readiness for a release of open-source-event-calendar.
---

# Prepare Release

How the CI gates and the tag release work: skill `release-pipeline`.

Walks through this plugin's release-readiness checklist end to end, asking
before every file edit or environment change. Never commits - that's left
to the user.

## Order of a release

**The version bump reaches `master` last, together with the tag.** WordPress.org reads
`Stable Tag` from trunk. With a new `Stable Tag` and no `tags/X.Y.Z` yet, it serves trunk as that release,
so sites can update to a version that was never tagged and that a later fix under the same number
will not reach (happened with 1.2.1). `release-context.sh` keeps a new `Stable Tag` out of trunk, and a
bump on `master` without its tag fails the pipeline.

1. **Fixes:** merged into `release-*`, then `master`, with the version unchanged. Trunk gets the code,
   sites stay on the tagged release. Everything worth changing is changed here, and rechecked by
   the maintainer **before** step 2. Merge commits say `Fixes #N` per ticket: GitHub links it, and closes
   the ticket when the commit reaches `master`.
2. **Checklist below:** first merge `master` into `release-*`, so the fast-forward at the end works and the
   combined code is tested before any tag exists (external PRs often land on `master`). Then, on a branch from
   `release-*` (`chore/version-X.Y.Z`): tests, metadata, translations (step 7, if not done
   on their own branch already), bump, changelog, Upgrade Notice, generated files. Merge it into `release-*` only, and let that pipeline
   go green. `release-*` deploys nothing.
3. **End, by the maintainer, only once nothing else is coming:** `master` takes the bump and the tag
   goes up with it (see skill `release-pipeline`, "Releasing to WordPress.org"). A later fix means a
   new version number.

Never push the bump to `master` to "try" it (a `X.Y.Z-dryrun` tag on `release-*` rehearses the deploy), and don't start the checklist's bump while fixes are
still expected.

## Steps

1. **Run the test suite.** Always re-run it yourself, even if the user says
   it already passed:
   ```
   vendor/bin/grumphp run --testsuite=all_tests
   ```
   If this fails, stop and report the failure. Do not proceed to release
   prep on a red test suite.

2. **Run the release check:**
   ```
   wp osec prepare_release
   ```
   This is read-only - it never edits any file. It fails on the *first*
   issue it hits (they run sequentially in one try/catch), so you'll only
   see one problem per run. Loop: fix the one reported issue → re-run this
   command → repeat, until it reports "Release metadata looks good."

   Route the failure message to the matching step below:

3. **If the failure says "WordPress core is outdated":**
   Ask the user before running `wp core update` (this mutates the dev
   environment's live WordPress install). If they agree, run it, then go
   back to step 2.

4. **If the failure says "'Tested up to' ... in README.txt is behind the latest WordPress version":**
   README.txt takes "Tested up to" from the installed WordPress (`wp osec make_readme`); after step 3 that is the
   latest. Regenerate it (step 6 does it too), then go back to step 2. The plugin header must not carry
   "Tested up to" (plugin-check 2.2.0: `plugin_header_tested_up_to_not_allowed`; removed 2026-11-17).

5. **If the failure says "version mismatch - OSEC_VERSION: ..."** (or the
   user is bumping to a new release version even without this failure):
   Do this on the `chore/version-X.Y.Z` branch, never on `master`. Ask the user for the target
   version number. Then ask before applying it
   - if they agree, update all three of these together in one pass:
   - `constants.php`: the `OSEC_VERSION` constant
   - `open-source-event-calendar.php`'s header: the `Version:` line
   - `open-source-event-calendar.php`'s header: the `Stable Tag:` line

   Then go back to step 2.

6. **Once step 2 passes cleanly**, regenerate the release docs (these two
   commands write to disk - that's expected and correct here):
   ```
   wp osec make_readme
   cd hookster_markdown && node build.js
   ```

7. **Translations** (`languages/`, shipped but not gated by any check). Every release that changes a
   translatable string needs this; it was missed for 1.2.1 to 1.2.3. Start it early: the new strings need a
   fluent human check (translate.wordpress.org accepts no unchecked machine output), so do it on its own
   branch while the fixes are merged (`fix/translations-X.Y.Z` from `release-*`), not on the bump branch.
   ```
   /usr/local/bin/wp i18n make-pot . languages/open-source-event-calendar.pot
   /usr/local/bin/wp i18n update-po languages/open-source-event-calendar.pot languages/
   ```
   - `make-pot` with its defaults (excludes `vendor/`, `node_modules/`); compare the msgid count with the old file
     and name new and removed strings in the commit.
   - `update-po` (msgmerge) marks near matches `fuzzy`; they were mostly wrong in 1.2.0. Check each one, never
     keep one unread.
   - Translate the new strings with the existing terms (de: Veranstaltung, du; es: tú, Ajustes; fr: vous, flux,
     Paramètres). Drafts nobody fluent has checked stay `#, fuzzy` (not used at runtime). The maintainer
     checks German; Spanish and French need a fluent reviewer.
   - Check: `msgfmt --check --statistics` per `.po`, placeholders (`%s`, `%1$s`), HTML tags and leading/trailing
     spaces as in the original. Rebuild each `.mo` with GNU `msgfmt -o <file>.mo <file>.po`, **not**
     `wp i18n make-mo`: make-mo writes `fuzzy` drafts into the `.mo`, so unchecked text reaches sites (seen
     2026-12-29). Check: `msgunfmt <file>.mo | grep -c '^msgid '` = translated count + 1 (header).
   - After the release: upload the checked `.po` on translate.wordpress.org (the plugin's Stable sub-project,
     "Import Translations"; a Project Translation Editor can import them as Current). Language packs from there
     take precedence over the bundled files.

8. **Show a diff summary** of everything touched, for the user to review:
   ```
   git diff --stat README.txt hooks-and-filters.md open-source-event-calendar.php constants.php languages/
   ```
   Offer to show the full diff of any of these files if the user wants to
   look closer.

9. **Do not commit.** Tell the user the working tree is ready for review
   and that committing is their call, per this repo's convention (never
   commit unless explicitly asked).

10. **Do not merge the bump into `master`.** Say what's left for the end: "Order of a release" step 3.

## Notes

- `wp osec prepare_release` does not check `Requires at least` - that's a
  deliberate compatibility-floor decision (see `hookster_markdown`-adjacent
  git history / `git log -S"Requires at least: 6.7"`), not something to
  sync to "latest." Don't touch it as part of this flow.
- If `wp osec prepare_release` fails with a wordpress.org connectivity
  error ("version-check returned HTTP ..." or "could not parse the current
  WordPress version"), that's a network problem, not a release-metadata
  problem - report it plainly rather than treating it like steps 3-5.

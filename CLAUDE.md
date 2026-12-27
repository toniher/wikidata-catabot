# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

PHP command-line bots that edit Wikidata and Catalan Wikipedia (`README.md` is in Catalan).

## Commands

```bash
composer install                  # PHP 8.3+, addwiki/addwiki 4, league/csv 9
vendor/bin/phpunit                # offline unit tests
vendor/bin/phpunit --filter testDelete
php -l <file.php>                 # syntax check: there is no linter or build
```

```bash
php preProcessCSV.php <conf.json> <in.csv> [out.csv]    # resolve titles to Q ids, reformat dates
php importCSV.php <conf.json> <in.tsv> [task]           # EDITS Wikidata; task defaults to the first one
php batchAction.php <conf.json> <in.csv> <task>         # EDITS and CREATES Wikidata items
php processList.php <conf.json> <list.txt> <task>       # read-only; TSV report on stdout
php tableExport.php <conf.json> <in.csv>                # EDITS a Wikipedia page
php tableExportFromCSV.php <conf.json> <in.csv> <task> <page>   # OVERWRITES <page>
php addFromORCID.php <conf.json> <in.tsv>               # unfinished: only print_r's what it fetched
```

Scripts marked EDITS or OVERWRITES act on the live wikis with the credentials in the config, and there is no dry-run mode. Don't run them to try out a change unless asked.

## Configuration

Each run is driven by a JSON file (optional `useragent` key for the plain HTTP requests): `wikipedia` / `wikidata` blocks (`url`, `user`, `password`, and `wikidata.langs` for search fallback), CSV options (`delimiter`, `enclosure`, `offset`), and usually `tasks.<name>`. The files under `conf/` are templates with placeholder passwords; real configs live outside the repo. `tableExport.php` is the exception to the `tasks` layout: its settings are top-level.

In `batchAction.php` tasks (`add`, `delete`, `headeradd`), a value of `$N` means column N of the current CSV row. Column 0 is the item (title or Q id) and becomes the label if an item has to be created. `headeradd` only handles aliases, and replaces the existing aliases for that language. `headerdelete` is not implemented.

`preProcessCSV.php` uses `positions` (columns to resolve to Q ids) and `dpositions` / `dschema` / `dschemaout` (date columns and formats).

In `add` entries, a new qualifier or reference is only appended to a statement that already has some. For item values a different qualifier replaces the existing ones; for other types it creates a new statement. `delete` only removes statements matching the configured qualifier and reference, and removes nothing if the row leaves either one empty.

## Architecture

The root scripts are independent entry points with procedural code. `lib/` holds the shared functions, all loaded by Composer (`autoload.files`):

- `bootstrap.php`: config, task selection, API client (logs in on the first request), `WikibaseFactory`, CSV reading. It hides `E_DEPRECATED` because the data-values 2.x libraries required by addwiki emit them.
- `wiki.php` / `table.php`: Wikipedia page read/write and wikitable formatting.
- `resolve.php`: `retrieveWikidataId()` passes Q ids through, then tries the Wikipedia page's `wikibase_item`, then `wbsearchentities` in each of `wikidata.langs`.
- `action.php`: statement building for `batchAction.php` (`performAction`, `createItem`, `assignValueObject` for the value types).
- `wpprocess.php`: per-language Wikipedia queries for `processList.php` (currently only the `fullpagecount` process).

`importCSV.php` has its own `addStatement()` with a fixed column layout (title, value item, date qualifier, reference URL), so a fix in `lib/action.php` may need repeating there. Its `refadd` / `forceref` / `wrongref` options control reference rewriting.

The intended flow is to run `preProcessCSV.php` first and feed its output to the editing scripts, to avoid creating duplicates on Wikidata.

`conf/processList/deumil/process.sh` is the contest pipeline: `processList.php` → `tableExportFromCSV.php` (task `importa10000`) → SQLite history via `updateSQLite.php` (schema in `modif.sql`). It has hardcoded `/home/toniher` paths and calls the separate `user-contribs-classifier` repo. It and `processImporta10000()` read the report by column position, so changing the `processList.php` columns (set by `langs_main` / `langs_article`) affects both.

`helpers/cantic/` (VIAF ids from CANTIC, then `batchAction.php`) is a standalone one-off job.

## Pitfalls

- `wbeditentity` (the revision saver) does not delete statements that are missing from the data. Removal goes through `wbremoveclaims`, as `performAction()` does. `importCSV.php` removes wrong references in memory before saving a whole entity.
- A save sends the whole entity back, so every value type on Wikidata must be listed in `createDataModelFactory()`.

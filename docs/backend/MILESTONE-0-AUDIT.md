# Milestone 0 — Repository and Runtime Audit

Audit date: 15 December 2026

## Repository baseline

- Branch: `main`
- Remote: `origin` points to `https://github.com/flexbox-studiocode/planet_shoes_purwokerto`
- HEAD: `531dbf6 tambah md untuk backend`
- Existing local changes were preserved:
  - modified `package-lock.json`
  - untracked `.php-version` containing `8.5`
- Protected directories `.docs/` and `.planet_shoes-planning/` have no working-tree changes.
- Repository contains Laravel storefront foundation, Vite assets, frontend tests, and no `database/` directory or migrations.

## Dependency audit

| Component | Required | Found | Result |
|---|---:|---:|---|
| Laravel | 13 | 13.46.0 | PASS |
| PHP | 8.4 | 8.5.13 | BLOCKED: target runtime mismatch |
| MySQL service | 8.4 | Lerd MySQL 8.4 installed | PASS: service availability |
| Project database | MySQL database | `planet_shoes` configured but absent from Lerd DB list | BLOCKED: no project database wiring |
| Node | >=22.12 | 22.24.0 | PASS |
| Composer | project lockfile | 2.11.4 | PASS |
| PHP extensions | Laravel/MySQL baseline | `pdo_mysql`, `mbstring`, `xml`, `ctype`, `openssl`, `tokenizer`, `bcmath`, `fileinfo` available | PASS |

`phpunit.xml` does not configure a dedicated testing database. Database-dependent tests cannot be safely added until Milestone 1 configures one.

## Environment audit

- `.env.example` defaults to MySQL and contains no credentials.
- Local `.env` exists but has blank MySQL username/database connection is not known-good.
- Lerd site resolves to `planet_shoes_purwokerto.test` using PHP 8.5.
- Lerd diagnostics report PHP 8.4 installed but FPM stopped; PHP 8.5 FPM running.
- MySQL 8.4 is installed. Current Lerd database list does not contain `planet_shoes` or `planet_shoes_testing`.

## Test baseline

| Check | Result | Detail |
|---|---|---|
| `composer validate --strict` | PASS | `composer.json` valid |
| `npm test` | PASS | 40 tests passed |
| `npm run build` | PASS | Vite 7.3.8 production build completed |
| `php vendor/bin/phpunit` | FAIL | 1 of 9: literal `data-category-next` assertion receives escaped HTML; 2 deprecations |
| `php vendor/bin/pint --test` | FAIL | Pre-existing formatting in HomeController, SeoManager, bootstrap/providers.php, config/auth.php |
| Protected folder check | PASS | No changes in `.docs/` or `.planet_shoes-planning/` |

## Risks

1. PHP 8.5 is active although project policy specifies PHP 8.4. Do not create a compatibility baseline on 8.5 alone.
2. No migrations exist. Database state cannot be reconstructed from an empty database.
3. Project database and separate test database are not configured.
4. Existing PHP tests and formatting gate already fail. These must be repaired before a clean Foundation checkpoint.
5. `package-lock.json` local modification and `.php-version` are existing user changes. Do not stage, revert, or overwrite them.

## Blockers

```text
BLOCKER ID: BLOCKER-RUNTIME-01
TITLE: Active PHP runtime differs from mandated PHP 8.4
DESCRIPTION: Lerd site and CLI use PHP 8.5.13; PHP 8.4 FPM is installed but stopped.
WHY BLOCKED: Milestone 1 requires reproducible validation on target PHP 8.4.
REQUIRED INFORMATION: Approval to switch this local site to PHP 8.4, or explicit project policy change to PHP 8.5.
AFFECTED MILESTONE: 1–4
CAN CONTINUE OTHER WORK: YES
SAFE TEMPORARY APPROACH: Audit and documentation only; do not claim Foundation quality gate passes.
```

```text
BLOCKER ID: BLOCKER-DATABASE-01
TITLE: Project MySQL database is not provisioned
DESCRIPTION: `.env` specifies `planet_shoes`, but Lerd does not list that database and no testing database exists.
WHY BLOCKED: Migration, factory, seeder, and database feature tests need isolated MySQL databases.
REQUIRED INFORMATION: Approval to configure local project database via Lerd MySQL 8.4.
AFFECTED MILESTONE: 1–16
CAN CONTINUE OTHER WORK: YES
SAFE TEMPORARY APPROACH: No destructive DB commands executed.
```

## Next action

Switch site to PHP 8.4, provision local MySQL database plus isolated test database, then implement Milestone 1 migrations.

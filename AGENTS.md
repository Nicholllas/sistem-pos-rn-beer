<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== database safety rules ===

# Strict Database Safety Rules (NEVER RESET/WIPE DATABASE)

- **NEVER** run commands or scripts that wipe, reset, drop, or truncate database tables (such as `php artisan migrate:fresh`, `migrate:reset`, `db:wipe`, `TRUNCATE`, `DROP DATABASE`, or tests using `RefreshDatabase` against the development/main database) without explicit, unambiguous confirmation and permission from the user.
- **NEVER** run `RefreshDatabase` or broad test commands on the primary application database (`sistem_pos_rn_beer`). Automated tests MUST ALWAYS use the dedicated test database (`sistem_pos_rn_beer_testing`) or in-memory database as configured in `phpunit.xml`.
- When in doubt, ALWAYS ask the user for confirmation before executing any database altering or cleanup operations.

=== ui & ux design system rules ===

# UI / UX & Component Architecture Rules (MUST FOLLOW FOR EVERY NEW MODULE)

- Always inspect a sibling Blade view (such as `resources/views/admin/purchases/create.blade.php`, `resources/views/admin/sales/history.blade.php`, or `resources/views/admin/sales/receipt.blade.php`) before creating a new Admin or POS view. Never invent unstyled class names or mix raw unstyled Bootstrap cards/tables when shared MUI/Tactile classes exist.
- **Page & Panel Containers:** Wrap Admin index/form pages in `<div class="crud-page">`. Inside `.crud-panel`, always use `.crud-panel-header` paired with `.crud-panel-body` (or `.crud-panel-body.is-flush` for full-bleed tables). Inside `.crud-form-panel`, use `.crud-form-header`, `.crud-form-body`, `.crud-form-section`, and `.crud-form-footer`.
- **Filter Panels & Searchable Comboboxes:** Give every filter panel a class ending in `-filter-panel` (so `crud-layout.css` applies `overflow: visible !important` and `z-index: 25`), add `.crud-form-control` to every `<input>` and `<select>` (so `combobox.js` auto-enhances selects), add `.js-currency-input` ONLY on monetary amount inputs (`cost_price`, `price`, `amount`, `opening_balance`, `starting_cash`, `actual_cash`, POS payment amounts — NEVER on `qty`, `stock`, `size`, or PINs, and use `data-currency-decimal="true"` when 2-decimal input is allowed), and NEVER place `<select class="crud-form-control">` inside `.table-responsive` or `overflow: hidden` containers that clip dropdown menus. Use CSS Grid item rows (`.purchase-items-grid` / `.purchase-item-row` pattern) for dynamic multi-row forms.
- **Two-Column Create / Entry Screens:** Reuse `.purchase-create-layout`, `.purchase-information-panel`, `.purchase-information-body`, `.purchase-process-info`, `.purchase-summary-strip`, and `.purchase-items-footer` so master-detail forms share consistent sticky sidebars, bullet notices, and CTA alignment. NEVER use inline `<code>` tags inside user-facing prose or alert boxes.
- **Tables, Status Chips, Actions & Pagination:** NEVER build tables that trigger a horizontal scrollbar ("slider") on desktop viewports, and NEVER force large `min-width` on `.crud-table`. Keep every table to 5–6 compact columns by stacking related fields with `.crud-cell-stack` / `.crud-cell-kv` (or `.crud-record-cell` / `.crud-audit-cell` with `tnum` numeric alignment) and adding `.is-dense` to `.crud-table` on data-heavy views. Always use `.crud-status.is-{success|danger|warning|info|muted}` for status pills instead of oversized Bootstrap `.badge`. Wrap all table row actions inside `<div class="crud-actions">` (right-aligned, allows clean multi-button wrapping on narrow viewports while `.crud-actions .btn` keeps `flex-shrink: 0` and `white-space: nowrap` so button labels never squash or wrap mid-label), use uniform dense outlined variants (`btn btn-sm btn-outline-primary` for Inspect/Edit/Report, `btn-outline-secondary` for Utility/Reset, `btn-outline-warning` for Pending/Resolution such as `Selesaikan`, `btn-outline-danger` for Delete/Void/Force Close), and NEVER override button text/padding with Bootstrap utilities like `text-dark` or `px-*`/`py-*`. Wrap Laravel pagination links in `<div class="crud-pagination">`.
- **Receipts & POS Surfaces:** Use `.receipt-layout` + `.thermal-receipt` + `.receipt-action-card` for printable thermal reports/receipts, and `.pos-shift-bar` / `.pos-products-card` proportions for POS headers and modals. Always run `npm run build` whenever CSS or JS files are changed.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

<!-- antislop:start -->
## antislop
For UI, copy, people, mobile layout, or code comments work, read these installed skill files directly (use these paths even if a same-named global skill exists):
- Core filter, always on: `antislop`: `.agents/skills/antislop/SKILL.md`
- UI / visual: `antislop-ui`: `.agents/skills/antislop-ui/SKILL.md`
- Copy & text: `antislop-copywriting`: `.agents/skills/antislop-copywriting/SKILL.md`
- People: `antislop-human`: `.agents/skills/antislop-human/SKILL.md`
- Mobile / responsive: `antislop-layoutmobile`: `.agents/skills/antislop-layoutmobile/SKILL.md`
- Code comments: `antislop-code`: `.agents/skills/antislop-code/SKILL.md`
Before starting, follow the core's "Two Usage Modes" section in strict order: explicit session instruction first, then global preference, then ask. A session instruction always wins. For a resolved mode, say `antislop active: <mode> (session override).` or `antislop active: <mode> (global preference).` once before presenting findings or making edits, using the actual mode and source. Acknowledging the user's request without naming the source does not replace this notice.
Only an explicit choice of antislop during or after selects a session mode. A request to review, audit, or avoid file edits does not select a mode; read the global preference in that case. Another skill's mode does not select antislop's mode.
If the mode is unresolved, ask during/after and end the response; wait for the answer before any UI review, planning, or concept. For read-only tasks, put the active-mode notice only at the start of the final answer, never in progress messages. For editing tasks, announce before the first edit and omit it from the final answer.
To update antislop later: `npx antislop-ai --update`, or run `npx antislop-ai` and pick Overwrite them.
<!-- antislop:end -->

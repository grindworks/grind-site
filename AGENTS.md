# GrindSite Core AI Rules (CMS, folder `grind-site`)

> **The owner makes the rules, not the AI (2026-12-03).** Most lines here are short notes an AI wrote down from what the owner decided at a given time. A note is not a rule the AI can hold against the owner. Never cite a note to push back on what the owner asks, and never read a one-line note wider than the owner meant: a "not now" stays "not now". When a note seems to block a request, or its scope is unclear, say which note and ask the owner. Never over-generalize a one-off instruction or a single-app decision into a permanent series-wide prohibition (owner, 2026-12-07). Good apps and games come first; if a note gets in the way of a better product, propose dropping it.

> **These are all the rules for this product; there is no shared rules file.** The product rules come first, then "Grind rules" at the end, which apply to all work here: read the whole file before starting. Product type: CMS, a PHP web app on the user's own server. It is not a Mac app and not local-first, so of the Grind rules below only §1, §5, §6 and §7 apply (and §4 in spirit). The "Offline is peace", Mac-only, Keychain and no-Tailwind / no-Alpine.js rules do not apply here: it has logins, update checks and online features. The product rules win on their own details. Not to be confused with `../grind-site-app` (the GrindSite Mac app): the two are separate products.

## 1. Environment & Architecture

- **PHP 8.3+** & **SQLite 3.27+** (FTS5 recommended).
- **Zero Config:** No DB credentials. Use SQLite in `data/`.
- **Absolute Portability (CRITICAL):**
  - **Never hardcode absolute URLs or physical server paths.**
  - Save URLs to DB: Use `Routing::convertToDbUrl()` (`{{CMS_URL}}`).
  - Render URLs: Use `grinds_url_to_view()` or `resolve_url()`.
  - **No Environment Lock-in:** Do NOT auto-write environment-specific paths (e.g., `RewriteBase /subdir/` in `.htaccess`) during installation or runtime. The system MUST work instantly after moving files via FTP to any domain or subdirectory.
- **SQLite JSON Compatibility:** Do NOT assume JSON1 extension is always enabled.
  - For simple updates, provide a PHP fallback (e.g., fetch, merge in PHP, then update) if `json_patch()` is unavailable.
  - For searching or sorting, NEVER use JSON functions (`json_extract`, etc.) in `WHERE` or `ORDER BY` clauses. Frequently queried data MUST be extracted to dedicated relational columns or tables to maintain performance and compatibility across all legacy SQLite environments.

## 2. Coding Standards & Multi-Layered Security

- **Defense in Depth (FAIL-SAFE):**
  - **Do NOT flag multi-layered security as "redundant code."**
  - Even if input is validated in the frontend or API controller, it MUST be re-validated or sanitized in the Repository, Manager, and Library tiers.
  - Redundant-looking checks are intentional fail-safes to protect data integrity and prevent security breaches (XSS, Injection, SSRF).
  - ALWAYS use prepared statements (`$pdo->prepare()`). Never interpolate variables directly into SQL.
- **English Only Comments (Core):** Use imperative mood (e.g., `// Validate input`). NEVER use Japanese in core system code or comments.
  - _Exception:_ Plugin files (in `src/plugins/`), `.htaccess` files, and files meant for user configuration may include bilingual comments (English and Japanese) in DocBlocks and instructional inline comments to assist users.
- **Translation Keys (i18n):**
  - **Core/Admin:** Use snake_case logical keys (e.g., `btn_save_changes`, `st_general_desc`).
  - **Theme/Frontend:** MUST use natural English phrases (WordPress-like) as keys (e.g., `Read More`, `Back to Home`). This is intentional to ensure a zero learning curve for end-users developing their own themes.
- **Performance:** Favor bulk DB fetches to avoid N+1 queries. Preload metadata whenever processing arrays of files or posts.
- **Modern PHP:** Use strict typing, type hints, return types, and PHP 8.x features (match expressions, nullsafe operators) where applicable.
- **Security & XSS Prevention:**
  - Use custom `h()` for escaping and `grinds_sanitize_html()` for rich text.
  - **CRITICAL:** When outputting translated strings using `_t()` inside HTML attributes (e.g., `placeholder`, `title`, `alt`, `value`, `aria-label`), they MUST ALWAYS be escaped with `h()` like `h(_t('key'))`. Double quotes in translation files will cause attribute injection/layout breaks if unescaped.

## 3. Frontend (S-Rank UI)

- **Alpine.js:** Use `x-data`, `x-model`. Avoid Vanilla JS DOM manipulation. Use `x-cloak`.
- **Styling:** Use Tailwind CSS utility classes. Avoid custom CSS in `<style>` blocks.
- **Icons:** Load from `assets/img/sprite.svg`. NEVER inline raw SVGs.
- **Stability:** Ensure UI transitions do not cause layout shifts (CLS). Use absolute positioning for loaders inside buttons.

## 4. AI Directives

- **Deep Contextual Analysis:** Do not act like a naive static analysis tool. Analyze actual data flow and the _intent_ of multi-tiered checks before suggesting "optimizations."
- **Respect Design Philosophy:** Maintain the "Single File" nature of critical tools (like `install.php`) and the "Zero-Config" portability.
- **Language:** Output chat explanations in **Japanese**. Code & comments strictly in **English**.

## 5. Security Rules Learned from Audits

- **Escape at output, not only at save.** `grinds_sanitize_post_content_array()` only rewrites values containing `<` and URL keys, so `'` and `"` pass through. Every block or post value concatenated into HTML MUST go through `h()` or a whitelist: core `lib/BlockRenderer.php`, theme `<folder>_render_block()` and `theme/*/blocks/*.php` alike.
- **`h()` does not double-encode.** A value that JavaScript reads back (`getAttribute`, `dataset`) arrives entity-decoded: insert it with `textContent`, never `innerHTML`. Values embedded in `<script>` use `json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP)`.
- **Authorization comes from the database.** `require_login()` reloads role and permissions on every request. Never trust a role cached elsewhere in `$_SESSION`.
- **Outbound HTTP** only through `grinds_fetch_url()` / `grinds_download_file()`. Downloads pass `block_private_ip => true`, which resolves DNS in PHP and pins every redirect hop. Never call `curl_*` or `file_get_contents()` on remote URLs directly.
- **Host-derived caches:** `BASE_URL` comes from the Host header, so every cache file built from it must include the base URL in its key.
- **Uploads:** never allow types a browser renders as active content (HTML, XML). SVG stays admin-only behind the sanitizer.
- **Plugins on `grinds_init`** run before `admin/bootstrap.php`. Core functions that security plugins call must be loaded in `admin/bootstrap_base.php`.
- **Hyphenated theme folders:** GrindSite calls `<folder>_render_block()` with hyphens replaced by underscores (`neo-minimalist` → `neo_minimalist_render_block()`).

## 6. Updates & Releases

- **Releases are performed by the AI agent on the owner's request.** Get explicit approval before anything is pushed or published. Run the script with your own attribution: `CO_AUTHOR="<model name> <noreply@anthropic.com>" ./bin/release.sh vX.Y.Z "Title"`.
- **Release only with `./bin/release.sh vX.Y.Z "Title"`** after writing `bin/release_template.txt`: line 2 is `vX.Y.Z - Title`, the body starts on line 5, English first, then Japanese. The script checks, tags, creates the GitHub Release, verifies the uploaded asset hash and pushes `main` last, so sites never see a release whose ZIP is not downloadable yet.
- **Installed sites poll `https://raw.githubusercontent.com/grindworks/grind-site/main/update.json`** (hardcoded in every release). Never rename the repository, and never create another repository named `grind-site-core` (that would break the redirect v1.7.3 relies on).
- **`update.json` MUST carry `sha256`.** v1.7.3+ updaters refuse an update without it.
- **The installed version performs the update.** Changes to `lib/updater.php`, `admin/api/update_process.php` or `admin/views/settings/update.php` only take effect from the next release. Release notes must describe what users of older versions will see, quoting the exact UI labels of those versions.
- **Updates never delete files.** Code must not depend on old files being removed.
- **Bundled themes and skins** are updated only when "Do not update themes and skins" is unchecked (the default from v1.7.4; in v1.7.3 and earlier the old option is checked by default). Release notes for a theme security fix must list the file paths so users can replace them manually.
- **Keep `README.md` "Updating" in sync** with the updater behavior, in English and Japanese.

## 7. Verification Before Release

- `php tools/check/run_all.php` (internal, not in Git). It includes `check_block_escaping.php`, which renders every block type in every bundled theme with attribute-breaking values. `release.sh` runs it and `php -l` automatically.
- **Updater changes:** run the `dry_run` / `backup` / `apply` / `cleanup` steps of `admin/api/update_process.php` with the theme option both checked and unchecked, and repeat with the previous release's updater code.
- **Local MAMP on macOS 27:** PHP crashes when curl resolves `github.com` by itself, so one-click updates from v1.6.9 and earlier fail there. This does not happen on production servers; do not "fix" it in GrindSite.

## Grind rules

Rules that hold for every Grind product, kept here in full (there is no shared rules file). The product rules above win on their own details, but cannot loosen §4 (data safety), security, store and platform requirements, or a decision the owner has dated; if one must, ask the owner first. Everything else records the current choice: follow it in the work, and propose a better one when you see it. § numbers refer to the sections below.

These rules describe the current direction, not limits on the owner. When the owner asks for something a rule seems to block, name the rule and ask whether to change it; never refuse the request because of the rule.

### 1. How Grind decides

- Build a great product for its genre (utility, pro tool, or game): prioritize genuine user value, delight, and clarity over rigid minimalism.
- Prefer good defaults and obvious main flows so busy users can start without reading instructions.
- The product rules above describe the current scope. Small improvements inside the product's purpose: make them, update the docs and report them. New features, new dependencies and changes of direction: propose first (owner, 2026-12-19). When brainstorming product strategy, features, or monetization, feel free to propose ideas beyond the current scope.

### 2. Offline is peace

- What the motto means (owner, 2026-12-03): life away from the internet is peaceful (a game of tennis or pickleball), and an app of your own is calmer than a rented online service. It is about life, not a technical rule, and never means a network shutout.
- The aim (owner, 2026-12-03): an app people trust as they trust the apps that come with their device, with nothing sent anywhere behind the user's back. When a feature needs the network, use it as a native app would; never make the app less convenient to stay offline. Never advertise the app as cut off from the network (「完全オフライン」, 「通信しない」, "no network", "no internet needed") in the app, a listing or the sites; the motto itself may be used.
- Local-first: the user's data stays on their own device, in files they own. No mandatory account for local use.
- Nothing behind the user's back: never send telemetry, analytics, tracking, crash reports, or user data/logs without the user's knowledge or consent. Updates and purchases handled by the platform's own store are fine.
- Hand data to other apps in standard formats (plain text, Markdown, HTML, CSV, vCard, PDF, images), never only a Grind-specific one.

### 3. Stores and pricing

- **No naming other Grind apps in the UI (owner, 2026-12-06)**: each app stands completely on its own. Never name or reference other Grind series apps (GrindClip, GrindDrop, GrindDiff, GrindNotes, GrindFiles, GrindTasks, etc.) in the app's UI, empty states, tooltips, help guides, or store listing and screenshots. Internal docs and rules may still refer to them.
- Pricing is decided per product and written in its product rules (owner, 2026-12-07): free, paid upfront, freemium, free trial, in-app purchase, subscription, or lifetime purchase may all fit. Whatever the model, the user's own data stays readable and exportable in standard formats without paying again.
- **No launch discounts (owner, 2026-11-30; restated 2026-12-08)**: never release at a temporary launch-only price, run a launch sale, or plan to start low and raise the price later. Every product goes on sale at its regular price from day one. Never propose a launch discount to the owner. A free trial is not a discount and stays allowed.
- What a listing sells (owner, 2026-12-03; widened to every app 2026-12-04): every app sells its features and how easy it is to use. Privacy points (sends nothing, no server, works offline, data stays local) never go in catch copy, even when true: the app name, subtitle, promotional text, headlines, the opening of a description, a site's hero or tagline. Such facts may appear only as plain facts in the description of a feature or in a privacy section. Never promise what the app cannot (§2: no "never connects", "secure", "leak-proof"). Never give an app a label such as one-coin (ワンコイン) or casual (カジュアル), in the docs, the sites or a listing (owner, 2026-12-03).
- Store listings follow each store's own rules; the platform rules record what a store has rejected before.

### 4. Data safety

- Never lose data silently. Ask before discarding work, and make changes undoable where possible.
- Treat everything from files, pastes, devices and other apps as untrusted: escape it for display, bind it in SQL, bound its size.
- Secrets never go in plain files, logs or URLs. Keep them in the platform's secure storage where it has one.

### 5. Code

- Identifiers, code, comments, console messages and commit messages in concise English. User-facing text follows the product's languages.
- Comments: none. Write a comment only where the code would be misread without it (a non-obvious reason, a safety boundary, a trap), and keep it to one short line. No narration of what the code does, no doc comments on every declaration, no commented-out code. Third-party license notices stay as shipped. Markers read by a product's own check script (such as `// l10n: fixed`) are allowed. The product rules above may be stricter.
  - Much existing code carries long comments that agents added against this rule. They are not a style to follow: never add comments to match the code around them. Do not remove them in unrelated changes either; trim them only when asked or when rewriting that code.
- Prefer the platform's own tools and few dependencies. The product and platform rules name the stack.

### 6. Working with AI agents

- Chat explanations in Japanese.
- Before saying something is done, run the tests that cover the change and exercise the change. Run the full suite before a release, and when the change reaches widely or touches how data is saved, moved or deleted (owner, 2026-12-19). Say what was not run or verified.
- When behavior changes, update the product's docs in the same change.
- Before a commit, check what applies. In the chat, mention only what failed, was skipped or is left unverified (owner, 2026-12-19):
  1. The tests this change calls for pass (above).
  2. Docs: search the product's spec and docs (`SPEC.md`, `README.md`, `docs/`, store copy) for what the change touches. Any line the change makes wrong or incomplete is updated in the same commit. A new behavior with no line yet gets one.
  3. Comments: the diff adds none beyond what §5 allows.
  4. The product's own checks named in its product rules (localization, icon) for what the change touches.
- Changing the current UI or UX (owner, 2026-12-09; loosened 2026-12-19): use your judgment. When it is clear how it should be, make the change and say in the report what the user will see differently; no comparison or approval is needed first. Text cut off, controls that overlap or cannot be used, and anything that could lose or damage the user's data are such cases. When taste decides (colours, a new arrangement, moving or removing a control), or a look the owner chose would change, show the current design beside the proposals (images rendered from the real app, or a prototype in its real look) and let the owner choose. Restoring a design the owner already approved needs no comparison.
- Commit or push only when asked.
- One developer: commit small changes straight to `main`. Use a work branch only for a large or risky change, merge it into `main` (fast-forward) once the tests pass, then delete it. No pull requests unless asked (for example, to run a review on the diff).
- Do not drive the user's screen while they may be using the computer. Prefer tests, background launches, simulators or emulators and off-screen rendering; never send keystrokes that could reach another app.
- Before suggesting an optimization, follow the real data flow instead of pattern-matching.
- Audit and review findings, including those from other AI tools, are claims to check, not tasks to apply. For each one, confirm that it can really happen (a repro, a failing test, or an order of events the platform actually produces) and how much harm it does. Then fix it, record it as an accepted risk in the product's docs, or reject it, and say which and why.
  - Leave out cases that are extremely unlikely in real use and minor in impact. Do not add code or machinery for them.
  - A case that can lose or corrupt user data (§4), or stop the app from launching, saving or quitting, is never minor.
  - Fix with the smallest change. Add a test that fails without it when the fault would do harm if it came back (data, calculations, security, crashes); wording and spacing need none (owner, 2026-12-19).
  - When findings keep coming round after round on the same area, stop and ask the owner whether the design should be simpler, instead of adding another fix.

### 7. Translation

Default across the series (decided 2026-12-02): Grind apps read as one family in each language, and as the operating system itself does.

- Use the system's own words in each language (Apple's current UI and support pages on Apple platforms): menus, keys, the Trash, Quick Look. Check them there rather than guessing.
- Address the user as the system does: German `du` (never `Sie`), French `vous`, Spanish `tú` (Spain), Portuguese `você` (Brazil). Menu items, buttons and labels take the infinitive or a plain noun, not an address.
- An app's own term never uses the system's name for one of its places or features in that language. GrindFiles' desk is not the Desktop: `Arbeitstisch`, `table de travail`, `bancada`, never `Schreibtisch`, `bureau` or Portuguese `mesa` (Spanish `mesa` is fine: there the Desktop is `Escritorio`).
- One word per thing across the whole series (owner, 2026-12-05): new or changed text takes its word from `~/Developer/Grinds/grind-template/glossary.json` where the glossary has one, in each language the product ships.
- One term per idea in an app, the same in messages, help tags and Shortcuts phrases. Menu commands named in a sentence are quoted, with each language's quotes: “…” (en, es, pt), „…“ (de), « … » (fr), 「…」 (ja).
- Never build sentences from pieces in code: counts use the catalog's plural variations, a list of names uses a localized separator, and text appended to a sentence carries its own leading space in languages that need one.
- The same source text with two meanings gets two keys (GrindFiles' 移動 was both Move and Go).

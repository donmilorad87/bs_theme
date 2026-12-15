# Coding Standards — How to Use

This project enforces **WordPress VIP coding standards** on every PHP file under
`wp-content/` (themes, plugins, mu-plugins) and any root-level scripts. The
standards are configured at the **project root**, not inside the theme — so the
same ruleset applies to anything you add to the project later.

---

## What's installed

At the project root (`/home/milner/Desktop/ctwptest/`):

| File | Purpose |
|------|---------|
| `composer.json` | Project dev dependencies (phpcs, VIP standards, WordPress stubs) |
| `phpcs.xml.dist` | The ruleset itself — extends `WordPress-Core`, `WordPress-Extra`, `WordPress-VIP-Go`, `WordPressVIPMinimum`, `PHPCompatibilityWP` |
| `vendor/bin/phpcs` | The linter (reports violations) |
| `vendor/bin/phpcbf` | The auto-fixer (rewrites code where safe) |
| `vendor/php-stubs/wordpress-stubs/` | WordPress function/class signatures for IntelliSense |
| `.vscode/settings.json` | VS Code wired to use the binaries above on save |

The theme keeps its own `composer.json` for **runtime** dependencies
(`firebase/php-jwt`, `phpmailer`) and **PHPUnit** (theme tests) — those don't
belong at the project root.

---

## First-time setup

```bash
cd /home/milner/Desktop/ctwptest
composer install
```

That's it. After this you have `vendor/bin/phpcs` and `vendor/bin/phpcbf`
ready to use anywhere in the project.

---

## Running the standards from the terminal

All commands run from the project root:

```bash
# Lint the entire project (themes + plugins + everything else under wp-content)
vendor/bin/phpcs

# Lint a single file or folder
vendor/bin/phpcs wp-content/themes/blazing-sun/includes/Cpt/ContactFormCpt.php
vendor/bin/phpcs wp-content/themes/blazing-sun/includes/

# Just a count, no per-line output
vendor/bin/phpcs --report=summary

# Auto-fix what's mechanically safe (indentation, whitespace, alignment, quotes, etc.)
vendor/bin/phpcbf
vendor/bin/phpcbf wp-content/themes/blazing-sun/includes/

# Composer shortcuts
composer lint            # = vendor/bin/phpcs
composer lint:summary    # = vendor/bin/phpcs --report=summary
composer fix             # = vendor/bin/phpcbf
```

---

## Inside VS Code (live feedback + format on save)

You need two extensions installed in your VS Code (search the Extensions
sidebar by ID):

- `valeryanm.vscode-phpsab` — **PHP Sniffer & Beautifier**. Wires phpcs/phpcbf
  into the editor. This is the one that does the work.
- `bmewburn.vscode-intelephense-client` — **Intelephense**. PHP IntelliSense.
  Picks up the WordPress stubs so `wp_*` functions auto-complete and don't
  show as "undefined".

After installing, reload the window (`Ctrl+Shift+P` → *Developer: Reload Window*).

What you get:

| Behavior | Where it comes from |
|----------|---------------------|
| Red/yellow squiggles under code that violates VIP rules | phpsab → phpcs (live, as you type) |
| Hover tooltip showing the sniff name (e.g. `WordPress.Security.EscapeOutput.OutputNotEscaped`) | phpsab |
| `Ctrl+Shift+M` Problems panel listing every violation grouped by file | VS Code's standard diagnostics view |
| **Format on save** rewrites indentation/whitespace/quotes to match WordPress style | phpsab → phpcbf with our `phpcs.xml.dist` |
| `wp_get_post_terms()` autocompletes with full signature | Intelephense + WordPress stubs |
| `Ctrl+.` quick-fix | DEVSENSE PHP Tools / Intelephense |

> If you open just the **theme folder** in VS Code instead of the project
> root, the theme has its own `.vscode/settings.json` that points at the same
> binaries via relative paths (`../../../vendor/bin/...`). It works either way.

---

## Three things that often confuse people

### 1. phpcbf doesn't fix everything phpcs reports

The two tools share the same ruleset, but they do different jobs:

- **phpcs (lint)** = "Here are *all* the violations." Includes
  security-critical issues (missing `esc_html()`, missing nonces, direct
  `$wpdb` queries, capability checks, etc.).
- **phpcbf (auto-fix)** = "Here's the subset I can rewrite safely without
  guessing intent." Only mechanical fixes: indentation, alignment, quote
  style, brace placement, spacing, trailing whitespace.

That's why the squiggles in your editor often persist even after save: the
formatter ran, it fixed everything it could, and what's left needs a human
to decide (e.g. "should this `$_POST['email']` be wrapped in `sanitize_email()`,
`sanitize_text_field()`, or `is_email()` validation?"). Format-on-save
**never makes those decisions for you**.

### 2. Format on save is *intentionally* quiet on most files

Once a file's indentation / whitespace is already clean, `Ctrl+S` produces no
visible change. That's a feature — phpcbf is doing its job, finding nothing
to fix. The first save on a long-untouched legacy file may produce a big
diff (it'll fix every formatting violation in the whole file at once); use
*Save Without Formatting* (`Ctrl+K Ctrl+Shift+S`) if you want to skip it for
a particular save.

### 3. The high violation count is normal

Running `composer lint:summary` will report thousands of errors and
warnings. That doesn't mean the project is broken — it means the codebase
predates this ruleset and a lot of legacy code violates VIP-strict rules
(escaping, nonces, prefixes, capability checks). The intent is:

- **New code** should pass `phpcs` cleanly (CI gate would block it).
- **Legacy code** is fixed incrementally as you touch each area.

---

## Adding the standards to a new theme or plugin in this project

You don't have to do anything. The project-root `phpcs.xml.dist` already
matches:

```xml
<file>.</file>
```

…which means it lints **every PHP file under the project root** that isn't
explicitly excluded. Drop a new theme in `wp-content/themes/your-theme/` and
running `vendor/bin/phpcs` from the project root will lint it automatically.

If you want to **exclude** a third-party theme/plugin you don't maintain,
add an `<exclude-pattern>` line to `phpcs.xml.dist`:

```xml
<exclude-pattern>*/wp-content/plugins/some-third-party-plugin/*</exclude-pattern>
```

If you want **stricter** rules on one specific folder, you can drop a
`phpcs.xml.dist` *inside that folder* — phpsab will pick the closest one
when linting files there. For most projects, the single root ruleset is
enough.

---

## Tweaking the ruleset

Edit `phpcs.xml.dist` at the project root. Common changes:

```xml
<!-- Disable a specific noisy sniff project-wide -->
<rule ref="WordPress.Files.FileName.NotHyphenatedLowercase">
    <severity>0</severity>
</rule>

<!-- Allow a different prefix in addition to "bs_" -->
<rule ref="WordPress.NamingConventions.PrefixAllGlobals">
    <properties>
        <property name="prefixes" type="array">
            <element value="bs_"/>
            <element value="myclient_"/>
        </property>
    </properties>
</rule>

<!-- Bump the minimum WordPress version (changes which deprecation sniffs fire) -->
<config name="minimum_supported_wp_version" value="6.7"/>
```

After any change to `phpcs.xml.dist`, delete `.phpcs.cache` once and run
`vendor/bin/phpcs` again — phpcs caches per-file results and stale entries
won't reflect rule changes.

---

## Verifying everything is wired correctly (60-second smoke test)

```bash
cd /home/milner/Desktop/ctwptest
vendor/bin/phpcs --version           # → PHP_CodeSniffer version 3.13.x
vendor/bin/phpcs -i                  # → list must include WordPress-VIP-Go, WordPressVIPMinimum
vendor/bin/phpcs --report=summary    # → counts errors/warnings per file
```

In the editor:

1. Open any `.php` file.
2. You should see red/yellow squiggles within ~1 second.
3. Hover one — the sniff code (e.g. `WordPress.Security.NonceVerification.Missing`) appears.
4. Type something obviously wrong (mess up indentation), save → it snaps back to clean indentation.

If any of these fail, see the **Troubleshooting** section below.

---

## Troubleshooting

| Symptom | Cause | Fix |
|---------|-------|-----|
| `vendor/bin/phpcs: No such file or directory` | Composer deps not installed | `cd /home/milner/Desktop/ctwptest && composer install` |
| Editor shows zero squiggles, save does nothing | phpsab extension not installed in your VS Code window | Extensions sidebar → search `valeryanm.vscode-phpsab` → Install → Reload Window |
| Save reformats but in a different style than terminal phpcbf | Wrong default formatter — DEVSENSE took the slot | `Ctrl+Shift+P` → *Format Document With...* → pick **PHP Sniffer & Beautifier**, then *Configure Default Formatter for PHP* |
| `WARNING: Encountered unknown sniff "Foo.Bar.Baz"` | A renamed/removed sniff in `phpcs.xml.dist` | Check the ruleset, remove the stale `<rule ref="…">` |
| Output panel says "PHPCBF was not found" | phpsab path setting points somewhere wrong | Check `.vscode/settings.json` → `phpsab.executablePathCBF` |
| Editor squiggles disagree with `vendor/bin/phpcs` from terminal | Stale phpcs cache | Delete `.phpcs.cache` at project root |

For phpsab debug logging:

1. Set `"phpsab.debug": true` in `.vscode/settings.json`.
2. Reload window.
3. `Ctrl+Shift+U` → dropdown → **PHP Sniffer & Beautifier** → look at the spawn commands and exit codes.

---

## File map (where each piece lives)

```
ctwptest/
├── composer.json          ← project-wide dev tooling (phpcs, vipwpcs, stubs)
├── phpcs.xml.dist         ← THE ruleset (lints everything below this folder)
├── vendor/
│   ├── bin/
│   │   ├── phpcs          ← linter binary
│   │   └── phpcbf         ← formatter binary
│   ├── automattic/vipwpcs
│   ├── wp-coding-standards/wpcs
│   └── php-stubs/wordpress-stubs/wordpress-stubs.php  ← WP IntelliSense
├── .vscode/
│   ├── settings.json      ← editor wired to vendor/bin/phpcs+phpcbf above
│   └── extensions.json    ← recommends phpsab + intelephense + others
├── notes.MD               ← this file
└── wp-content/
    ├── themes/
    │   └── blazing-sun/
    │       ├── composer.json     ← theme-only deps (jwt, phpmailer, phpunit)
    │       └── .vscode/
    │           └── settings.json ← uses ../../../vendor/bin/... so theme-only open still works
    └── plugins/
        └── …               ← any new plugin gets linted automatically
```

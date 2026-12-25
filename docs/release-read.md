# Release read: v0.1 against SPEC

Commit read: `69b19aa` (main, 2026-12-25). Issue #113.

## How it was done

`src/`, `uninstall.php` and the main file were read against SPEC §6 (Must never), §7 and the parity table, with most attention on every entry point that takes input. Then the plugin was used by hand in a real browser on the dev stack (WordPress 7.2, Chrome, admin user) at 1280 px and 390 px. The by-hand run was done through the browser's DevTools, not a Playwright script.

## Security look

- **REST** (`src/Core/Rest.php`, `src/Rest.php`): every route is registered through one helper that sets the permission callback itself (`manage_options`, filterable with `perfllms_capability`) and cannot be overridden by a caller. Cookie-authenticated requests need the REST nonce, which core checks. Routes with input declare argument types (`on`: boolean, `types`/`blocked`: arrays of strings, `id`: digits only in the route pattern).
- **SQL**: every query that takes a value goes through `$wpdb->prepare` (`Listed.php`, `Reads.php`, `Lifecycle.php`); the remaining queries (`DROP TABLE`, `COUNT(*)`) interpolate only the table name the plugin builds itself.
- **WP-CLI** (`src/Cli.php`): commands run with the privileges of the person running WP-CLI; input is validated with exit code 2 for bad values.
- **Admin output**: the views escape with `esc_*` throughout (108 calls in `src/Admin`).
- **Not read line by line:** `Markdown/Converter.php`, `Frames.php` and `Blocks.php` (the converter's link-scheme and script handling rely on its tests), `JobRunner.php`, and the multisite paths of `Lifecycle.php`. They were not run on a multisite network by hand.

## SPEC §6: Must never

| Rule | What proves it |
| --- | --- |
| 1 Publish something a visitor couldn't read | `ListedTest` (reasons, draft, left-out, noindex), `SeoPluginsTest`, `RouterTest::test_private_left_out_and_posts_page_addresses_give_null`, `Markdown/RendererTest`. By hand: only the published page and post were listed and copied. |
| 2 robots.txt rule for anything but a listed AI bot | `Robots/RulesTest` (`test_all_17_in_order_and_never_a_search_engine_or_star`, `test_another_plugins_rule_is_kept_before_the_block`). By hand: ticking GPTBot added exactly the comment lines, one `User-agent: GPTBot` and one `Disallow: /` after the existing text. |
| 3 Block / ranking-boost wording | `StringsTest::test_no_promise_words`, `test_bots_note_is_unconditional`. By hand: the AI bots tab opens with "robots.txt is a request, not a lock." |
| 4 Nothing public before the owner asks | `RouterTest::test_fresh_activation_serves_nothing`. By hand: after a build, `/llms.txt`, `.md` addresses answered 404 and robots.txt was unchanged until each switch was ticked. |
| 5 No host but the site itself | `org/no-outbound.spec`, `HttpTest`. By hand: the only failed request in the console was the admin-bar avatar (`ERR_NAME_NOT_RESOLVED`, not ours). |
| 6 Store who a visitor is | `ReadsTest::test_the_cap_is_enforced_on_every_500th_row`, `test_old_rows_are_trimmed_and_the_table_has_six_columns`, `test_other_agents_and_statuses_write_nothing`. |
| 7 Touch files it didn't make | `LiveCheckTest`; the plugin writes no file (no `file_put_contents`/`fopen` writes in `src/`). |
| 8 Unbounded work | `JobRunnerTest`, `JobsTest`, `RouterTest` query-budget tests. By hand: a build ran as a queued job and the screen showed "Building llms.txt: 0 posts read" with a Cancel button until the job ran. |

## SPEC §7 and the parity table (v0.1 rows)

| Row | Proof |
| --- | --- |
| `llms.txt` generated, previewed, published | `LlmsTxt/BuilderTest`, `RouterTest`; by hand (below) |
| Titles/notes, grouped by post type | `BuilderTest`; by hand: `## Pages` and `## Posts` sections |
| Rebuilt within 15 minutes, no setting | `JobsRefreshTest`, `ChangesTest` |
| Rebuild now | `Admin/LlmsTabTest`; by hand: button present after a build |
| noindex from Yoast SEO and Rank Math | `SeoPluginsTest` (simulated values; neither plugin was installed here) |
| Leaves out what a visitor can't read | see Must never 1 |
| Choose post types | `Admin/LlmsTabTest`; by hand: Pages and Posts boxes |
| Developer filters | `perfllms_is_listed`, `perfllms_entry`, `perfllms_file`, `perfllms_capability` present in `src/` |
| Multisite, each site on its own | `MultisiteTest` (not used by hand) |
| Markdown copy of every listed post | `Markdown/ConverterTest`, `RouterTest`, `copies.spec`; by hand: both copies answered `text/markdown` |
| 17 bots, one tick each, what it changes | `BotsTest`, `Admin/BotsTabTest`, `bots.spec`; by hand: three groups of 6, 5 and 5 bots, each with the operator's wording and link |
| Live check | `LiveCheckTest`, `live-check.spec` (not pressed by hand) |
| Reads for the last 30 days | `ReadsTest`, `reads.spec`; by hand: empty state only |
| WP-CLI, Copy diagnostics, Site Health | `CliTest`, `Core/DiagnosticsTest`; by hand: `wp performant-llms status` ran |

## Used by hand

Dev site, fresh WordPress 7.2 with the default Sample Page and Hello world post. "Not a person's click" below means the step was done with a script in the page or WP-CLI rather than a mouse.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Activate | Active, one menu entry under Settings, no notice outside our screen. | — |
| Build preview | Clicking it showed "Building llms.txt: 0 posts read" with Cancel and a greyed button. The job stayed queued until the queue ran (one-minute WP-Cron tick; I ran it with WP-CLI). Then the preview showed 2 entries. | Preview box readable, wraps long addresses; no sideways scroll. |
| Publish llms.txt | Ticking the switch left `/llms.txt` at 404 until a second build ran (queued, run with WP-CLI); then 200, `text/plain`, `nosniff`. The "Nothing is published yet" banner stayed until the page was reloaded. | Same; layout fine. |
| Markdown copies | Switch on: `/sample-page.md` and the post's `.md` answered 200 `text/markdown` with title and Source line. `/index.md` is 404 because the front page shows posts (as SPEC says). | Tab fits. |
| AI bots | Ticking GPTBot and saving put the exact block in robots.txt; the status line then read "1 AI bot is asked to stay away." The tick was a scripted click. | **Page scrolls sideways by about 20 px**: the three tables are 401 px wide. The operator-text column is about 100 px wide, so rows are very tall. Filed as an issue (below). |
| Reads | Empty state with the "anyone can copy a name" note. No bot read was recorded: the browser can't send a bot's user-agent. | No overflow. |
| Deactivate | `/llms.txt` 404; robots.txt without our block. One in-browser fetch of a `.md` address returned 200 right after deactivation and 404 on the next try. The responses carry `ETag` and `Last-Modified` but no `Cache-Control`, so a browser may reuse a copy it already holds; not reproduced further. | — |
| Uninstall (`wp plugin uninstall --skip-delete`) | No `perfllms*` option and no table left. | — |

The Check live files button, the left-out form, "Keep data" and Copy diagnostics were looked at but not used.

## Found

- AI bots tab tables overflow at 390 px: <https://github.com/Performant-Web/performant-llms-txt/issues> (issue titled "AI bots tab: tables overflow the screen at 390 px").
- No `Cache-Control` on `llms.txt` and the copies (observation above; no issue filed).
- A first build takes up to a minute on a site where WP-Cron is only triggered by visits and Action Scheduler's queue runs each minute; the screen says "0 posts read" with no hint of why.

## Not checked

Multisite by hand; Yoast SEO and Rank Math (not installed); the live check by hand; a real bot read and the Reads tables with rows (at either width); sub-folder installs; the Markdown converter's edge cases beyond its tests; a Playwright pass (the by-hand run used DevTools); object cache.

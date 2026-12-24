# SPEC: Performant LLMs.txt

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-llms-txt` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | search-growth |
| Last updated | 2026-12-19 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-llms-txt.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfllms_` (options, hooks, table); REST `performant-llms/v1`; namespace `Performant\LlmsTxt`; CLI `wp performant-llms` |

## 1. One-liner

Publish llms.txt and Markdown copies of your pages, choose which AI bots may crawl your site, and see which ones read them. No account needed.

(142 characters.)

**This plugin contains no AI.** It publishes plain text files and robots.txt rules that AI crawlers may read, and it counts their reads. It never contacts an AI service, or any other outside service (STANDARDS N4 and N5).

## 2. The problem and who has it

People now ask AI assistants what they used to type into a search box, and the bots behind those assistants read websites. A site owner wants three things and today gets them from three places, or from a large SEO suite that asks for an account: a tidy `llms.txt` index of the site, a clean text copy of each page without the theme around it, and a say over which AI bots may take the content. Then comes the question nobody answers: does any bot actually read these files?

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or marketer | "Give AI assistants a clean, current picture of my site" | An `llms.txt` that is right without setup, stays current, and never lists a page it shouldn't |
| Publisher or writer | "Let AI search quote me, but keep my work out of model training" | One tick per bot, each saying in plain words what it changes, and proof the rule is live |
| SEO consultant or agency | "Show the client whether this did anything" | A count of which AI bots read `llms.txt` and which pages, from the command line too |
| Developer | "Don't break my robots.txt, my cache or my membership rules" | Nothing written to disk, nothing on normal page loads, filters for every list |

## 3. Evidence: the pains we fix

From 55 one- and two-star reviews of the category's top plugins, keyword-tagged, 13% from the last 24 months (factory research, 2026-12-06), and the plugin pages read on the dates in §16. Review titles are the reviewers' words; the rest is paraphrased.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | "Annoying ads in the dashboard": the plugin's own adverts shown across wp-admin | [review, 2023-06-13](https://wordpress.org/support/topic/annoying-ads-in-the-dashboard/) | One submenu, nothing outside our own screen, no notice after activation (STANDARDS N1, N2) |
| P2 | "Does not allow own API key" (the reviewer could only use the plugin's own metered credits); "This is a scam STAY AWAY" (the reviewer reports marketing email that kept coming after unsubscribing). Two of the plugins in §4 ask for a licence key or an email address before they work | [review, 2025-03-25](https://wordpress.org/support/topic/does-not-allow-own-api-key/), [review, 2018-12-08](https://wordpress.org/support/topic/this-is-a-scam-stay-away/) | No account, no key, no email address, no credits. Nothing in the plugin is metered and nothing is sent to us (§13) |
| P3 | "Not for Pro – confusing for beginners": options unclear, tools hard to find | [review, 2025-08-08](https://wordpress.org/support/topic/not-for-pro-confusing-for-beginners/) | One screen with four tabs. Every switch says what becomes public; every bot rule says what it changes (F5); every problem shows its cause and fix (F6, F8) |
| P4 | "Slowed website down" | [review, 2016-08-16](https://wordpress.org/support/topic/slowed-website-down/) | Nothing runs on normal page loads (+0 queries, §10). The file is built in the background and served from one stored value |
| P5 | Two llms.txt plugins overwrite each other's file, and one release fixed a fatal error when a second generator was active (the closest competitor's own FAQ and changelog) | [Website LLMs.txt, FAQ and changelog 8.6.4](https://wordpress.org/plugins/website-llms-txt/) | We never write a file to disk and never touch another plugin's file (STANDARDS N9). The live check (F6) says which one is answering at the address and what to do |
| P6 | Pages that a logged-out visitor cannot read ended up in the file: the closest competitor's FAQ explains why the file got smaller once they were left out | [Website LLMs.txt, FAQ](https://wordpress.org/plugins/website-llms-txt/) | Must never 1: only listed posts (F1), and every copy is made as a logged-out visitor sees the page (F4) |
| P7 | A robots.txt setting that blocks more than the owner meant (factory research: "never block search engines by mistake") | factory `research/performant-llms-txt.md`, "The gap we'd fill" | Must never 2: rules are written only for bots on the bundled list of AI bots, never for `*` or a search engine's crawler, and each tick shows what it affects (F5) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Website LLMs.txt](https://wordpress.org/plugins/website-llms-txt/) | 50,000+ | 2026-12-01 (API, 12-06); "2 weeks ago" on the page copy of 2026-12-18 | 4.7/5 (12 by star: 9 five, 2 four, 1 three, 0 two, 0 one; the page also says "13 reviews") | The closest plugin: a maintained `llms.txt` with SEO-plugin noindex respected, post type choice, multisite, no paid tier | No Markdown copy made from a page (a file can be attached by hand); no AI bot rules; its bot detection was removed in version 8.5.0; writes a file to the site root; its optional add-on for counting AI-referred visits needs an email address and loads a script that sets cookies |
| [GEO Plugin by Squirrly SEO](https://wordpress.org/plugins/squirrly-seo/) | 30,000+ | 2026-12-04 (API, 12-06); "7 hours ago" on the page copy of 2026-12-19 | 4.6/5 (682 by star: 596, 22, 14, 9, 41; 7% are 1–2★) | `llms.txt` and `llms-full.txt`, per-bot AI crawler rules in its robots.txt settings | A complete SEO suite; connecting needs an email address and its cloud tools a free account; its page lists many outside services |
| [GetGenie](https://wordpress.org/plugins/getgenie/) | 70,000+ | 2026-11-22 (API, 12-06); "2 days ago" on the page read 2026-12-19 | 4.8/5 (120: 109, 7, 1, 0, 3; 3% are 1–2★) | An AI writing assistant with AI-readiness scores | Its page names no `llms.txt`, AI crawler rule or Markdown feature; needs a licence key; free use is a monthly word credit |
| [ThinkRank SEO](https://wordpress.org/plugins/thinkrank/) | 20,000+ | 2026-12-02 (API, 12-06); "1 day ago" on the page copy of 2026-12-16 | 4.9/5 (41: 39, 0, 1, 0, 1; 2% are 1–2★) | `llms.txt`, per-bot allow or disallow, and a view of which AI crawlers fetch the site, without an account for the core features | A complete SEO suite, so it overlaps the SEO plugin a site already has |

**Our angle in one sentence:** the three things a site needs for AI crawlers (the index, the clean copies, the bot rules) in one small plugin that works beside the SEO plugin already installed, publishes nothing until the owner has seen it, and shows whether any bot reads it.

**Parity with the closest competitor's free version.** Read from the wordpress.org pages on the dates in §16 (descriptions only; no plugin was installed). The closest is Website LLMs.txt, which has no paid tier; rows from the other pages are added below it.

| Their free version | Ours | Where |
| --- | --- | --- |
| Generates and maintains `llms.txt`, an index of the site's important public URLs | v0.1 | F2, F3 |
| Titles, descriptions and grouping in the file | v0.1: title, a one-line note, grouped by post type | F2 |
| Regenerates when content changes; a schedule setting (immediate, daily, weekly) | v0.1: rebuilt within 15 minutes of a change, with no setting to choose | F2 |
| "Generate Now" | v0.1: Rebuild now | F2 |
| Respects noindex set in Yoast SEO, Rank Math, SEOPress and AIOSEO | v0.1 for Yoast SEO and Rank Math; SEOPress and AIOSEO later | F1 |
| Leaves out content a logged-out visitor cannot read, membership-restricted posts included | v0.1 for posts that are not published or have a password, and for content hidden through the `the_content` filter; pages protected in another way are left out by the owner (the left-out list, the `perfllms_is_listed` filter) | F1, F4, Must never 1 |
| Choose post types | v0.1 | F1 |
| Customise titles or descriptions per entry | later; v0.1 has the `perfllms_entry` filter | §9 |
| Attach a Markdown file to a post or page by hand | not doing: v0.1 makes the copy from the page itself, for every listed post | F4 |
| Developer filters and hooks | v0.1 | §9 |
| WooCommerce: respects product visibility | later; in v0.1 products can be chosen as a post type and are listed like any other | F1 |
| LifterLMS support; taxonomies in the file | later | — |
| Multisite: each site has its own rules and file | v0.1 | §11 |
| Writes the file to the site root, or to the uploads folder behind a rewrite rule | not doing: v0.1 answers the address through WordPress and writes no file | F3, P5 |
| "Clear caches", "Delete and recreate" | not needed: there is no file on disk and no cache of ours beyond the stored file, which Rebuild now replaces | F2 |
| Optional add-on that attributes visits referred by AI tools (needs an email address, loads a script, sets cookies) | not doing: it tracks visitors and needs an account | Must never 5 |
| *Squirrly, ThinkRank:* allow or disallow named AI crawlers in robots.txt | v0.1: one tick per bot, 17 bots | F5 |
| *Squirrly:* `llms-full.txt` | later; v0.1 gives every listed post its own Markdown copy instead | F4 |
| *ThinkRank:* which AI crawlers fetch the site | v0.1 for the files this plugin publishes (`llms.txt` and the copies); visits to ordinary pages later, because recording them means work on every page load | F7 |
| *Squirrly, GetGenie, ThinkRank:* AI-readiness audits and scores, AI writing | not doing: no AI in the plugin (STANDARDS N5) | — |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | LLMs.txt |
| Tags (up to 5) | llms.txt, ai crawlers, robots.txt, markdown, ai search |
| Other phrases for the readme | llms.txt wordpress; block gptbot wordpress; markdown version of wordpress pages; ai crawler log wordpress; which ai bots crawl my site |

How these were chosen: the closest competitor is named for "LLMs.txt", and the file name is what people type. The other phrases are the factory research's seed searches; volumes were not measured (METHOD.md, known limits). Tags name the file formats and the kind of bot, never another plugin (NAMING rule 4).

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 4 changes a default the closest competitor uses (its page describes the file as generated automatically); one click after a preview is the whole cost, so the product is not worse.

1. **Publish something a logged-out visitor could not read.** Only listed posts (F1) appear in `llms.txt` or get a copy: never a draft, a scheduled, private or password-protected post, a post of a type that isn't public, or a post an SEO plugin marks noindex. Every copy is rendered with no user logged in, whoever asks for it, so content that a plugin hides from visitors through the `the_content` filter is hidden in the copy too. `llms.txt` is right as of its last build: a post that stops being listed leaves it within one refresh (15 minutes), and a copy is always made from the post as it is at that moment. A plugin that protects a page in another way (by redirecting the request, for example) cannot be seen from here: the readme says to leave such pages out with the left-out list or the `perfllms_is_listed` filter.
2. **Write a robots.txt rule for anything but a listed AI bot.** The only lines the plugin adds are two comment lines that mark its block, `User-agent:` lines for ticked bots of the bundled list, and one `Disallow: /`. Never a rule for `*`, never one for a search engine's own crawler (`Googlebot`, `Bingbot`, `Applebot`), never `Allow`, `Crawl-delay` or `Sitemap`, and it never removes or rewrites a line that was already there.
3. **Call a rule a block, or a file a ranking boost.** robots.txt is a request that these operators say they honour; the screen says so, and says which operators state that a bot may not follow it. No string or readme line says `llms.txt` improves rankings, traffic or citations (a test greps for "guarantee", "boost" and "rank higher").
4. **Make anything public before the owner asks.** After activation no new address answers and robots.txt is unchanged. `llms.txt`, the copies and the bot rules each start with their own switch, and the owner sees the file before publishing it. A reactivation, or a reinstall after "Keep data", brings back the switches the owner had set (§14).
5. **Contact an AI service, or any host but the site itself.** The only requests the plugin makes are the live check's (F6): at most three, to the site's own addresses, when the owner starts it. No bot list is downloaded, no visit is reported anywhere, and no script, cookie or tracking of visitors exists (outbound-request test, STANDARDS N4 and N5).
6. **Store who a visitor is.** A read is stored as a time, a bot's key from the bundled list, and what was read. No IP address and no user-agent text is stored, and a request that names no listed bot is not stored at all.
7. **Touch files it didn't make.** The plugin writes no file. When a file named `llms.txt` or `robots.txt` in the site folder answers instead, it says so and never changes, moves or deletes it (STANDARDS N9).
8. **Do unbounded work** (STANDARDS N8). The file is built in the job runner in batches; a copy converts at most 512 KB of a page; the file has a link cap and the read log a row cap (§9). Saving a post only sets a flag.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| `llms.txt`: built from the listed posts, previewed, published with one switch, kept current | yes, up to 2,000 links |
| What is listed: post types, a left-out list, noindex from Yoast SEO and Rank Math, a filter | yes |
| Markdown copy of every listed post at its address ending in `.md` | yes |
| AI bot rules in robots.txt: one tick per bot, 17 bots in three groups, each with what it changes | yes |
| Live check: are the three files really answering, and if not, what is in the way | yes |
| Reads: which listed AI bots read `llms.txt` and which copies, for the last 30 days | yes |
| WP-CLI, Copy diagnostics, Site Health info, multisite (each site on its own) | yes |

The plugin does the whole job for one site, and all of it is free: no account, no card, no key, nothing sent to us.

**Not doing (v1), and why:**
- **`llms-full.txt`** (every page's text in one file): it grows with the site, so it needs its own size rules. Each listed post already has its own copy; added if support asks.
- **Counting AI bots on ordinary pages:** it would mean a database write on normal page loads, which this plugin never does (§10). v0.1 counts reads of the files it publishes.
- **Checking a bot's IP address against its operator's published ranges:** a bot is recognised by the name it sends, and the screen says anyone can copy a name. Range lists change, and fetching them is an outside request (Must never 5).
- **Hard blocking** (answering 403 to a bot): robots.txt asks; refusing requests is a firewall's job.
- **Rules for part of a site** (one bot, one folder): v0.1 asks a bot to stay away from the whole site or not at all.
- **A `Link:` header or `<link>` tag on every page pointing to its copy** (the proposal's discovery hint): it adds output to every page load. The links in `llms.txt` point to the copies instead.
- **Editing titles and notes per entry, hand-written sections, links to other sites:** later; the `perfllms_entry` and `perfllms_file` filters cover it in v0.1.
- **Term archives, the posts page and other addresses that aren't a single post:** later.
- **Other training-preference signals** (the IETF `aipref` draft that one operator's page says it follows): later, once operators document one syntax (§16).
- **AI-written summaries, scores or audits:** never (STANDARDS N5).

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\LlmsTxt`, under `src/`), what starts it, its empty and error states, and what it leaves out. Capability for every screen, route and action: `manage_options` (filter `perfllms_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, `Listed` (without the SEO plugins), `LlmsTxt\Builder`, `LlmsTxt\Store`, `Jobs` (the build), the first parts of `Admin\Screen` (the llms.txt tab with its preview), `Rest` (`POST /build`, `POST /build/cancel`, `GET /status`, `POST /llms` without `on`, the left-out routes, `POST /settings`) and `Status` (the red table line, the build-failed and cap lines, grey), the lab (§12): F1 and F2. Every later milestone adds its own tab, routes and status-header lines to those three components. Three F2 boxes are ticked later: the newly published post and the "lists no page" header in milestone 2 (they need `Changes`, the refresh and the publish switch), the copy addresses in milestone 3. Milestone 2: `Router`, `Responder`, the publish switch, `Changes` and the refresh, `LiveCheck` for `llms.txt`: F3, and F6's first table (its copy and robots.txt parts arrive with milestones 3 and 4). Milestone 3: `Markdown\Renderer`, `Markdown\Converter` and the Markdown copies tab: F4. Milestone 4: `Bots`, `Robots\Rules`, `Reads` and their tabs: F5, F7. Milestone 5: `SeoPlugins`, WP-CLI, Copy diagnostics, the multisite suite: the rest of F1 and F8. Open questions 1 and 4 touch milestone 3; questions 3 and 5 milestone 4; question 2 milestone 5; question 6 changes no behaviour; none holds up milestones 1 and 2.

**Words used below.**
- *A listed post* passes every test of F1. Only listed posts appear in `llms.txt`, and only listed posts have a copy.
- *The file* is the `llms.txt` text stored by the last finished build. *A build* is one run of the build job to its end.
- *A copy* is the Markdown version of one listed post, made when it is requested and not stored.
- *A listed bot* is one entry of the bundled list in F5. *A read* is one answered GET request (status 200 or 304) for the file or a copy, sent by a listed bot.
- *The home path* is the path part of `home_url( '/' )`: `/` for most sites, `/blog/` for a site in a folder. *The site folder* is the folder `get_home_path()` returns (loaded from `wp-admin/includes/file.php` where needed).
- *The refresh* is the recurring background job of F2. *The status header* is the coloured line above the tabs (F8).
- The three *features* are `llms.txt`, Markdown copies and the AI bot rules. The first two are *on* when their switch is on; the bot rules are on when at least one bot is ticked.

**F1 What is listed.** Code: `Listed`, `SeoPlugins`. Settings live in the one option `perfllms_settings` (§9): `types` (post type names; default `page` and `post`; the choices are every public post type except `attachment`), `left_out` (post IDs, 1,000 at most). The llms.txt tab has a tick list of post types and a "Left out pages" box: a field that takes a page's address or its ID, with "Leave out", and the list of left-out pages, each with "Put back". The list applies to `llms.txt` and to the copies. A post is tested in this order, and the first failing line is its reason:

| # | Reason | Shown as | When |
| --- | --- | --- | --- |
| 1 | `not_found` | No page found | used only where the owner names a page ("Leave out", `explain`): a number is taken as a post ID and no post has it; anything else is taken as an address and `url_to_postid()` returns 0 |
| 2 | `type` | Its post type is not chosen | the post type is not in `types`, or is no longer public |
| 3 | `posts_page` | The page that shows your latest posts | it is the page set as the posts page (`page_for_posts`): its address shows an archive, which is out of scope |
| 4 | `status` | Not published | the status is not `publish` |
| 5 | `password` | Password protected | the post has a password |
| 6 | `left_out` | Left out by you | its ID is in `left_out` |
| 7 | `noindex` | Set to noindex in your SEO plugin | `SeoPlugins::noindex( $post )` is true: Yoast SEO or Rank Math is active and marks this post, or its whole post type, noindex (§15.2) |
| 8 | `filter` | Left out by a filter | `apply_filters( 'perfllms_is_listed', true, $post )` returns false |
| 9 | `listed` | Listed | none of the above |

`Listed::batch( $type, $page )` returns up to 200 posts of one type, newest `post_modified_gmt` first and highest ID first on a tie, from one query (status `publish`, no password, not in `left_out`, not the posts page), then drops those that fail the `noindex` and `filter` lines. `Listed::newest()` answers "the most recently modified listed post" wherever this spec asks for it (the example address of F4, the copy the live check asks for, the `empty` state): one query for the 200 most recently modified posts across the chosen types under the same conditions, and the first of them that passes the `noindex` and `filter` lines; when none of the 200 passes, there is no listed post for these purposes and the copies' state is `empty`.

"Leave out" and `explain` find the post the same way (`Listed::find()`): a number is a post ID; anything else is an address, resolved with `url_to_postid()`. WordPress may not resolve the address of a post that is not published, so such a post is named by its ID (the number in its edit screen's address); nothing in this spec depends on what `url_to_postid()` does with an unpublished post (§15.6). No post: "No page was found for that address or ID." (400 `perfllms_not_found`). Already 1,000 on the list: "The list holds 1,000 pages, the most it can. Put one back first, or use the `perfllms_is_listed` filter." (409 `perfllms_left_out_full`). Already on the list: nothing changes. A post of any status can be left out, an unpublished one by its ID. When a post is deleted for good, `Changes` removes its ID from the list. Out of scope: wildcard patterns, leaving out by category, a tick box in the post editor.
- [ ] Given 3 published posts, 2 published pages, 1 draft, 1 private page, 1 scheduled post and 1 password-protected page, with default settings, then exactly the 3 posts and 2 pages are listed, and the reasons of the other four are `status`, `status`, `status` and `password`.
- [ ] Given one of the 3 posts is left out by its address, then 2 posts and 2 pages are listed, its reason is `left_out`, and "Put back" lists it again.
- [ ] Given a page set as the posts page (Settings → Reading), then its reason is `posts_page`, it has no entry in the file, and its `.md` address gets WordPress's 404.
- [ ] Given a public post type `book` with 2 published books, then neither is listed until `book` is ticked, and both are after.
- [ ] Given a filter on `perfllms_is_listed` that returns false for one page, then its reason is `filter`.
- [ ] Given Yoast SEO is active and one post is set to noindex there, then its reason is `noindex`; the same with Rank Math (milestone 5).
- [ ] Given 1,000 left-out pages, when another is added, then the answer is 409 `perfllms_left_out_full` with the text above and the list is unchanged.
- [ ] Given an address that is not a page of this site, or the ID 999999 that no post has, then the answer is 400 `perfllms_not_found` and nothing is requested from that address.
- [ ] Given a draft whose ID is 42, when `42` is typed into "Leave out", then the draft is on the list.

**F2 Building `llms.txt`.** Code: `LlmsTxt\Builder` (the text), `LlmsTxt\Store` (the stored file and its flags), `Jobs` (the build job and the refresh), `Changes` (the hooks that flag the file as out of date). The file follows the `llms.txt` proposal, version 2.1 (§16): a title, a summary, then one section per post type with a list of links.

*What starts a build.* "Build preview" on the llms.txt tab (shown while no file exists); "Rebuild now"; saving `types`, "Links per section" or the summary, or changing the left-out list, when a file exists; switching `llms.txt` on (F3); switching Markdown copies on or off while `llms.txt` is on (the links change); the refresh, when the file is flagged out of date. One build runs at a time: `POST /build` during a build answers 409 `perfllms_busy`; any other trigger during a build flags the file out of date.

*The out-of-date flag* (in `perfllms_state`) is cleared when a build starts, so anything that flags the file during the build sets it again. How a build ends decides what follows: a build that finishes with the flag set starts one more build at once, whether `llms.txt` is on or not; a build that fails or is cancelled sets the flag, so the next refresh tries again while `llms.txt` is on (while it is off, nothing retries, and the tab still offers Rebuild now).

*Order of operations.* The build runs in the job runner (CORE C5) in batches of 200 posts or 20 seconds, whichever comes first. Its partial text is kept in the job's state; the stored file is replaced only when the build ends, so a cancelled or failed build leaves the earlier file in place.
1. Title: `# ` and the site's name (`blogname`, character references decoded, on one line); when that is empty, the home URL's host.
2. Summary: `> ` and the setting `summary` (plain text, 300 characters at most); when that is empty, the site's tagline (`blogdescription`); when both are empty, no summary line.
3. Sections: `page` first, `post` second, then the other chosen types by name, A to Z. Each is `## ` and the type's plural label (`labels->name`), then its entries from `Listed::batch`, in that order, one per line, until "Links per section" (`per_section`, 1 to 1,000, default 100) or the link cap is reached. A type with no listed post gets no section. A section is *cut* when it stopped at "Links per section" or at the link cap while the type's query still had rows that were not read; only then the line `The <n> most recently updated.` comes between the heading and the entries. Posts dropped for any other reason (noindex, a filter) never produce that line. Types that come after the cap was reached get no section.
4. An entry is `- [<title>](<address>)`, followed by `: <note>` when there is a note. The title is `post_title` with tags removed, character references decoded and white space collapsed; an empty title becomes the address's path. The address is the copy's address (F4) while Markdown copies are on, otherwise the permalink; always absolute. The note is the first of these that isn't empty: `SeoPlugins::description( $post )` (§15.2), the post's hand-written excerpt (`post_excerpt`); tags removed, character references decoded, white space collapsed. A note is never made from the post's content. The entry then passes through the filter `perfllms_entry` with these cleaned values; returning `null` drops it, and a dropped entry counts toward neither "Links per section" nor the cap. After the filter, and so also for values a filter returned: `[` and `]` in the title are escaped with a backslash, the note is cut at a word to 200 characters with `…`, and line breaks in either become a space.
5. The blocks (the title, the summary, each heading, each "most recently updated" line, each section's list of entries) are separated by exactly one blank line. The text ends with one line break, uses `\n` line ends and UTF-8 without a byte-order mark, passes through the filter `perfllms_file`, and is stored in the option `perfllms_file` with the build time (UTC), each type's number of entries, the total of entries, whether the cap was reached, and whether its links point to copies.

The link cap is 2,000 entries in the whole file (filter `perfllms_max_links`). At the cap the build stops. The cap counts as *reached* when the build stopped there with rows unread in the current type's query, or with a later chosen type not yet read; the status header is then amber: "llms.txt is at its limit of <cap> links, so some pages may not be listed.", with the fix: lower "Links per section", choose fewer post types, or raise the limit with the `perfllms_max_links` filter.

*Keeping it current.* While `llms.txt` is on, `Changes` flags the file out of date (no HTTP request, nothing scheduled) when: a post of a public type moves to or from `publish` (`transition_post_status`), or is saved while published (`save_post`); a post is deleted (`deleted_post`); the site's name, tagline or permalink structure changes (`update_option_blogname`, `update_option_blogdescription`, `update_option_permalink_structure`). The refresh is a recurring job, every 15 minutes, that exists while `llms.txt` or Markdown copies are on: the two switches add its schedule when the first of them goes on and remove it when both are off. Each run reads `perfllms_state` and (1) builds when the file is flagged, `llms.txt` is on and no build is running; (2) once per UTC day trims the reads (F7). When neither applies it makes that one query and ends.

Empty state of the tab, before any build: "No llms.txt yet. Build a preview to see exactly what would be public. Nothing is published until you switch it on." with the button. After a build the tab shows the file in a read-only box, "Built <date>, <n> pages", and Rebuild now. A build that lists nothing produces a file with the title and summary only, and the status header says so (F8). A build that fails (a database error, an exception) records the failure in the event log and sets `build_error` in `perfllms_state`; the status header is amber: "The last rebuild failed: <error>. The earlier file is still in place." Out of scope: sections typed by hand, links to other sites, an "Optional" section (the proposal dropped it in version 2.1).
- [ ] Given a site named "Example", tagline "Just another site", 2 published pages (About, modified 2026-01-02; Contact, modified 2026-01-01, with the hand-written excerpt "How to reach us") and 1 published post (Hello world, modified 2026-01-03), default settings and Markdown copies off, when a build finishes, then the file is exactly:

  ```
  # Example

  > Just another site

  ## Pages

  - [About](https://example.test/about/)
  - [Contact](https://example.test/contact/): How to reach us

  ## Posts

  - [Hello world](https://example.test/hello-world/)
  ```
- [ ] Given the same site with Markdown copies on, then the three addresses are `https://example.test/about.md`, `https://example.test/contact.md` and `https://example.test/hello-world.md`.
- [ ] Given 250 published posts and "Links per section" 100, then the Posts section has 100 entries, the 100 most recently modified, and the line "The 100 most recently updated." under its heading.
- [ ] Given 5 published pages, one of them dropped by a `perfllms_is_listed` filter, and "Links per section" 100, then the Pages section has 4 entries and no "most recently updated" line.
- [ ] Given `perfllms_max_links` filtered to 20, 15 published pages and 25 published posts, then the file has 15 page entries and 5 post entries, the Posts section has the line "The 5 most recently updated.", and the status header is amber: "llms.txt is at its limit of 20 links, so some pages may not be listed."
- [ ] Given a post titled `Rock & Roll [live]`, then its entry's title reads `Rock & Roll \[live\]`.
- [ ] Given a published file and a new post is published, then the post's save made no HTTP request and at most 2 queries of ours, the file is unchanged until the refresh runs, and has the new entry after it.
- [ ] Given a build is running and a post is published before it ends, then the flag is set again, and when the build finishes exactly one more build starts and its file has the new post.
- [ ] Given a build started by the refresh and nothing changed during it, then no second build starts and the flag is clear.
- [ ] Given a failed or a cancelled build while `llms.txt` is on, then the flag is set and the next refresh starts a build.
- [ ] Given a build is running, when `POST /build` is called, then the answer is 409 `perfllms_busy`; when Cancel is pressed, then the job stops within one batch and the earlier file is still stored.
- [ ] Given the lab makes the build's query fail, then the earlier file is still stored, the event log has the failure, and the status header shows the amber text above.
- [ ] Given no post is listed, then the file is the title and the summary only, and, once `llms.txt` is on, the status header is amber: "llms.txt lists no page."

**F3 Publishing and serving `llms.txt`.** Code: `Router`, `Responder`, `LlmsTxt\Store`. The llms.txt tab has the switch "Publish llms.txt at <home URL>/llms.txt", which can be used once a file exists (before that: 409 `perfllms_no_file`) and permalinks are not Plain (409 `perfllms_plain_permalinks`, with "Settings → Permalinks: choose any structure other than Plain. With Plain, WordPress never receives requests for this address."). Switching on stores the autoloaded option `perfllms_llms_on` as 1, marks the stored file *held* (a field of `perfllms_file`) and starts a build. A held file is never served: the stored text may be an old preview that lists a post which has since been unpublished, so the address answers only with the file of a build that ended after the switch went on. That build's file replaces the held one and is not held. If that build fails or is cancelled the file stays held, and the refresh tries again (F2). Switching off stores 0 and keeps the file.

`Router` runs on `wp_loaded`. It compares the request's path (the query string removed, percent-decoded) with the home path, and stops at the first line that applies:
1. The method is not GET or HEAD: nothing.
2. The permalink structure is Plain (the autoloaded option `permalink_structure` is empty): nothing, whatever the server passes on.
3. `perfllms_llms_on` is 1 and the path is exactly the home path followed by `llms.txt`: `Responder` answers with the file.
4. `perfllms_md_on` is 1 and the path ends in `.md`: F4.
5. Otherwise nothing: WordPress carries on as if the plugin were absent, and no query of ours has run.

The answer for the file: status 200; `Content-Type: text/plain; charset=utf-8`; `Last-Modified` (the build time); `ETag` (the MD5 of the body, in quotes); `X-Content-Type-Options: nosniff`; `X-Performant-Llms: llms`; the body exactly as stored. A request whose `If-None-Match` equals the ETag, or, when it sends no `If-None-Match`, whose `If-Modified-Since` is the build time or later, gets 304 with no body. HEAD gets the headers only. A GET is then passed to `Reads` (F7), and the request ends. The plugin sends no `Cache-Control` header: a cache or CDN in front of the site decides for itself. If the option `perfllms_file` is missing, or the file is held, `Router` does nothing and WordPress answers its own 404. Out of scope: writing a physical file; serving at any other address.
- [ ] Given the switch on and the build it started has ended, when `/llms.txt` is requested logged out, then the answer is 200, `text/plain; charset=utf-8`, the body exactly the stored file, with the header `X-Performant-Llms: llms`.
- [ ] Given the switch off, or the path `/llms.tx`, then WordPress answers as it would without the plugin (404), and the request made 0 queries of ours.
- [ ] Given the ETag from a first answer, when it is sent back in `If-None-Match`, then the answer is 304 with an empty body.
- [ ] Given a HEAD request, then the headers are those of the GET and the body is empty; given a POST, then the plugin does not answer it.
- [ ] Given a site whose home URL is `https://example.test/blog`, then the file answers at `/blog/llms.txt` and not at `/llms.txt`.
- [ ] Given a preview built while a post "Old news" was published, and that post is now a draft, when the switch goes on, then `/llms.txt` gets WordPress's 404 until the build ends, and no answer ever contains "Old news".
- [ ] Given no file was ever built, when the switch is set on through REST, then the answer is 409 `perfllms_no_file` and `perfllms_llms_on` stays 0.
- [ ] Given a fresh activation, when `/llms.txt` is requested, then WordPress answers 404 (Must never 4).

**F4 Markdown copies.** Code: `Router`, `Markdown\Renderer`, `Markdown\Converter`, `Responder`. The Markdown copies tab has the switch "Publish a Markdown copy of every listed page" (autoloaded option `perfllms_md_on`), refused with 409 `perfllms_plain_permalinks` while permalinks are Plain. It does not need `llms.txt` to be on.

*The copy's address* is the post's permalink without its final slash, followed by `.md`: `https://example.test/hello-world/` has its copy at `https://example.test/hello-world.md`. The static front page, whose permalink is the home URL, has its copy at the home URL followed by `/index.md` (§15.1).

*Finding the post.* For a path ending in `.md`, `Router` removes `.md`. When what is left is the home path followed by `index`, the post is the static front page, if the site has one. Otherwise the post is `url_to_postid()` of the home URL's scheme and host plus that path. Then, in order: no post was found; or the post is not listed (F1); or the post's copy address is not the address that was requested: `Router` does nothing, and WordPress answers its own 404.

*Making the copy* (`Markdown\Renderer`). For the rest of the request the current user is set to none (`wp_set_current_user( 0 )`), whoever is logged in. The post becomes the global post, and its HTML is `apply_filters( 'the_content', $post->post_content )`, which runs blocks, shortcodes, and any plugin that changes or hides content for visitors. Only the first 512 KB of that HTML is converted; when it was longer the copy ends with the line `(This copy stops here. The page is longer.)`. The copy is:

```
# <title>

Source: <permalink>

<the converted content>
```

The title is `post_title` with tags removed, character references decoded and white space collapsed, then escaped like any other text (below). The copy passes through the filter `perfllms_markdown( $markdown, $post )` and is sent with status 200; `Content-Type: text/markdown; charset=utf-8`; `Last-Modified` (the post's `post_modified_gmt`); `Link: <permalink>; rel="canonical"`; `X-Content-Type-Options: nosniff`; `X-Performant-Llms: md`. A request whose `If-Modified-Since` is that time or later gets 304, and a HEAD request gets the headers, both without the content being rendered. A GET is passed to `Reads`, and the request ends. Nothing is stored.

*Conversion* (`Markdown\Converter`): one pass over the HTML's tokens with WordPress's `WP_HTML_Tag_Processor` (`next_token()`, §15.4); no regular expressions over HTML, no DOM extension, no library.

| HTML | Markdown |
| --- | --- |
| `h1` to `h6` | a line of one to six `#`, a space and the heading's text, with a blank line before and after |
| `p`, and the end of any other block (`div`, `section`, `article`, `main`, `aside`, `header`, `footer`, `figure`, `figcaption`, `details`, `summary`, `address`, `dl`, `dt`, `dd`) | a paragraph, with a blank line after |
| `br` | two spaces and a line break |
| `strong`, `b` | `**text**` |
| `em`, `i` | `*text*` |
| `a` whose `href` is `http`, `https`, `mailto` or `tel`, or relative (made absolute against the permalink) | `[text](address)`; with any other `href`, or none, the text alone; with no text, nothing. An `img` inside an `a` counts as its text: `[![alt](image address)](address)` |
| `img` with a non-empty `alt` and a `src` that is `http`, `https` or relative (made absolute against the permalink) | `![alt](address)`; without `alt`, or with any other `src` (a `data:` image, for example), nothing |
| `ul` and `ol` items | `- item`, or `1. item`, `2. item` …; a list inside a list is indented four spaces per level |
| `blockquote` | each line starts with `> ` |
| `pre` | a line of three backticks, the text with character references decoded and otherwise as it is, a line of three backticks (four when the text contains three) |
| `code` outside `pre` | the text, character references decoded and otherwise as it is, between single backticks |
| `hr` | `---` |
| `table` | one line per row, `\| cell \| cell \|`; after the first row a line of `\| --- \|` cells, one per cell of that row; a line break inside a cell becomes a space and `\|` in a cell is escaped |
| `script`, `style`, `noscript`, `template`, `iframe`, `svg`, `math`, `canvas`, `video`, `audio`, `object`, `embed`, `form`, `button`, `input`, `select`, `textarea`, `nav`, and comments | nothing, and nothing from inside them |
| any other tag | the tag is dropped and its text kept |

Text outside `pre` and `code`: character references are decoded; white space is collapsed to one space; a backslash goes before `\`, `` ` ``, `*`, `_`, `[`, `]` and `<`, and before `#`, `>`, `-`, `+` or a number followed by a full stop at the start of a line. More than one blank line in a row becomes one. The copy ends with one line break.

Inline rules (`strong`, `em`, `a`, `img`, `code`, `br`) apply inside headings, link text, list items and table cells. Blocks inside blocks: a `p` or other block inside a list item or a table cell adds no blank line (its text joins the item or cell, a space between two of them); a list inside a table cell becomes its items' text joined by spaces; paragraphs inside a `blockquote` are separated by a line holding only `>`; a `blockquote` or `pre` inside a list item is indented with the item. The lab has one fixture pair for each of these four, and one for a linked image.

Empty state of the tab (switch off): "Markdown copies are off. When on, every listed page also answers at its address ending in .md, for example <the copy address of the most recently modified listed post; the example is left out when no post is listed>. Each copy is made from the page as a logged-out visitor sees it." Out of scope: detecting pages that a membership plugin protects without the `the_content` filter (Must never 1); storing copies; copies of archives, the posts page or search results; the `Accept: text/markdown` header on the page's own address; a `<link>` tag or `Link:` header on the page itself.
- [ ] Given a published post "Hello world" at `/hello-world/` whose content is `<h2>Hi</h2><p>A <strong>bold</strong> <a href="/about/">link</a>.</p>`, and copies on, when `/hello-world.md` is requested logged out, then the answer is 200, `text/markdown; charset=utf-8`, and the body is exactly:

  ```
  # Hello world

  Source: https://example.test/hello-world/

  ## Hi

  A **bold** [link](https://example.test/about/).
  ```
- [ ] Given a draft and a scheduled post with the slugs `a-draft` and `next-week`, a private page, a password-protected page and a left-out page, when `/a-draft.md`, `/next-week.md` and the other three's copy addresses are requested by a logged-in administrator, then each answer is WordPress's 404 (for the first two it makes no difference whether WordPress resolves the address: a post that is not found and a post that is not listed get the same answer).
- [ ] Given the lab's filter that replaces a page's content with "Members only" for logged-out visitors, when a logged-in administrator requests its copy, then the body contains "Members only" and none of the page's own text.
- [ ] Given copies off, when `/hello-world.md` is requested, then WordPress answers 404 and the request made 0 queries of ours.
- [ ] Given `If-Modified-Since` set to the post's modified time, then the answer is 304 and the `the_content` filter did not run.
- [ ] Given a page whose rendered HTML is 4 MB, then at most 512 KB is converted and the copy ends with the "stops here" line.
- [ ] Given a static front page, then `/index.md` answers with its copy; given a home page that shows the latest posts, then `/index.md` gets WordPress's 404.
- [ ] Given the lab's fixture for each row of the conversion table, then the output is the fixture's expected Markdown; given content with `<script>alert(1)</script>` and a link whose `href` is `javascript:alert(1)`, then the copy contains neither "alert" nor "javascript:".
- [ ] Given Plain permalinks, when the switch is set on, then the answer is 409 `perfllms_plain_permalinks` and the tab shows the fix.

**F5 AI bot rules in robots.txt.** Code: `Bots` (the bundled list and the matching of a user agent), `Robots\Rules` (the `robots_txt` filter), the AI bots tab of `Admin\Screen`. The list is a constant in `Bots`, shipped with the plugin and changed only by a plugin update; nothing is downloaded. A bot is on the list only when its operator publishes a page that names its robots.txt token and what it is for (§16). `ua` is the text looked for in a request's `User-Agent` header (F7); two tokens are never sent as a user agent.

| Key | robots.txt token | Operator | Group | `ua` | What the operator's page says (read 2026-12-19) |
| --- | --- | --- | --- | --- | --- |
| `gptbot` | `GPTBot` | OpenAI | training | `GPTBot` | Collects content that may be used to train its models |
| `claudebot` | `ClaudeBot` | Anthropic | training | `ClaudeBot` | Collects content that could be used for model training |
| `google-extended` | `Google-Extended` | Google | training | none | A token, not a crawler: controls use for training Gemini models and for grounding outside Search. Does not change inclusion or ranking in Google Search |
| `applebot-extended` | `Applebot-Extended` | Apple | training | none | A token, not a crawler: opts content out of training Apple's models. Pages can still appear in Apple's search results |
| `meta-externalagent` | `meta-externalagent` | Meta | training | `meta-externalagent` | Crawls for training AI models or improving products |
| `amazonbot` | `Amazonbot` | Amazon | training | `Amazonbot` | Improves Amazon's products; may be used to train Amazon's AI models |
| `ccbot` | `CCBot` | Common Crawl | training | `CCBot` | Builds an open collection of crawl data that anyone can use |
| `oai-searchbot` | `OAI-SearchBot` | OpenAI | search | `OAI-SearchBot` | Finds pages to show in ChatGPT search. A site that opts out does not appear in ChatGPT search answers |
| `claude-searchbot` | `Claude-SearchBot` | Anthropic | search | `Claude-SearchBot` | Indexes pages for search results in Claude. Blocking it may reduce the site's visibility there |
| `perplexitybot` | `PerplexityBot` | Perplexity | search | `PerplexityBot` | Finds and links pages in Perplexity's search results; not used for model training |
| `amzn-searchbot` | `Amzn-SearchBot` | Amazon | search | `Amzn-SearchBot` | Search in Amazon products such as Alexa; not used for model training |
| `meta-webindexer` | `meta-webindexer` | Meta | search | `meta-webindexer` | Improves Meta AI's search results; allowing it helps Meta cite and link the site |
| `chatgpt-user` | `ChatGPT-User` | OpenAI | user | `ChatGPT-User` | Fetches a page when a ChatGPT user asks. The operator says robots.txt rules may not apply to it |
| `claude-user` | `Claude-User` | Anthropic | user | `Claude-User` | Fetches a page when a Claude user asks. Blocking it stops Claude reading the page for that user |
| `perplexity-user` | `Perplexity-User` | Perplexity | user | `Perplexity-User` | Fetches a page when a Perplexity user asks. The operator says it generally ignores robots.txt |
| `amzn-user` | `Amzn-User` | Amazon | user | `Amzn-User` | Fetches a page for a user's question. The operator says it may not follow every robots.txt rule |
| `meta-externalfetcher` | `meta-externalfetcher` | Meta | user | `meta-externalfetcher` | Fetches a link a user asked for. The operator says it may bypass robots.txt |

The tab shows the three groups under these headings: **Training** ("Bots that collect pages to train AI models or to build data sets"), **AI search** ("Bots that find pages so an AI assistant can link to them. Asking these to stay away takes the site out of that assistant's search"), **Asked by a person** ("Fetches made when someone asks an assistant about a page. Several operators say robots.txt may not apply"). Each row has the bot, the operator, the sentence from the table, a link to the operator's page (the address in §16), and the tick "Ask it to stay away"; each group has "Tick all" and "Untick all". Above the groups, always: "robots.txt is a request, not a lock. These operators say they honour it, with the exceptions noted. Changes can take about a day to be noticed. A bot that is asked to stay away can't read llms.txt or the copies either." Saving stores the ticked keys in `blocked` (in `perfllms_settings`) through `POST /bots`; a key that is not on the list is refused: 400 `perfllms_unknown_bot`, nothing stored.

`Robots\Rules` hooks the `robots_txt` filter at priority 99. With no bot ticked it returns the text unchanged. Otherwise it returns the earlier text with the line breaks at its end removed, then `\n\n`, then this block: the ticked bots' tokens in the order of the table, one `User-agent:` line each, then one `Disallow: /`, each line ending in `\n`:

```
# BEGIN Performant LLMs.txt
User-agent: GPTBot
User-agent: ClaudeBot
Disallow: /
# END Performant LLMs.txt
```

A crawler that finds its own name obeys that group in place of the `*` group, and combines it with any other group that names it (RFC 9309, §16), so the block asks each ticked bot to stay away from the whole site and changes nothing for any other crawler. Whether WordPress's robots.txt is what crawlers actually get depends on the server (a file of that name, a site in a sub-folder); the live check (F6) finds out whether the block is really there, and when it isn't the tab shows the block with a Copy button and where to paste it. Empty state (nothing ticked): "No AI bot is asked to stay away. This plugin leaves robots.txt as it is." Out of scope: rules for a folder, `Allow` rules, `Crawl-delay`, bots that are not on the list, refusing requests.
- [ ] Given no bot is ticked, then the robots.txt answer is byte for byte what it is with the plugin inactive.
- [ ] Given `gptbot` and `claudebot` are ticked, then the answer is the earlier text (without the line breaks at its end), one blank line, and exactly the block above.
- [ ] Given all 17 are ticked, then the block has 17 `User-agent:` lines in the table's order and one `Disallow: /`, and none of its `User-agent:` lines names `*`, `Googlebot`, `Bingbot` or `Applebot` (the token `Applebot-Extended` is a different token and is there).
- [ ] Given `POST /bots` with `blocked: ["gptbot", "googlebot"]`, then the answer is 400 `perfllms_unknown_bot` and the stored list is unchanged.
- [ ] Given another plugin's `robots_txt` filter added `Disallow: /private/` for `*`, then that line is still in the answer, unchanged.
- [ ] Given every row of the table, then the tab shows its sentence and a link to the operator's page, and the four "user" rows that carry an exception show it.

**F6 The live check.** Code: `LiveCheck`. It answers "is what I switched on really reachable?" by asking the site itself. Started only by: the button "Check live files" (beside the status header, on every tab); the screen's script, once, after a switch or the bot ticks were saved (the owner's own action; after `llms.txt` is switched on it waits for the build to end, since a held file does not answer); `wp performant-llms check`. Never by activation, a page load or a scheduled job. Each run makes at most three GET requests, one per feature that is on, in the order `llms.txt`, a copy, robots.txt, through CORE C7 (purpose `live_check`, 5-second timeout, C7's retries set to 0, redirects not followed, no cookies, user agent `PerformantLlmsTxt/<version>`). C7 writes one event-log entry per request (host, status, milliseconds). The addresses: `<home URL>/llms.txt`; the copy address of the most recently modified listed post; `<scheme>://<host>/robots.txt` at the root of the home URL's host. A feature in the state `plain` or `empty` gets no request.

Each feature has one state. `off`, `plain` and `empty` are worked out whenever the screen, `GET /status` or a CLI command needs them and are never stored. The others are stored in `perfllms_state` under `live`, with a detail and the time. Switching a feature on or off, or saving the bot ticks, sets that feature's stored state to `unchecked`. For each table, the first matching line applies.

`llms.txt` and the copies (the header value expected is `llms` for the file and `md` for a copy):

| # | State | Shown as | When | Detail | Fix shown |
| --- | --- | --- | --- | --- | --- |
| 1 | `off` | Off | the feature is off | — | — |
| 2 | `plain` | Needs permalinks | the permalink structure is Plain | — | Settings → Permalinks: choose any structure other than Plain |
| 3 | `empty` | No page is listed | copies only: no post is listed, so there is no copy to ask for | — | Choose post types on the llms.txt tab, or publish a page |
| 4 | `unchecked` | Not checked | no check since the last change | — | Check live files |
| 5 | `failed` | Could not check | the request failed (timeout, DNS, TLS, connection refused) or answered 401 or 407 | the error or the code | "This site could not reach itself: <error>. See Site Health → Status → loopback requests." For 401: "The host asks for a password before WordPress loads." |
| 6 | `live` | Live | status 200 and the header `X-Performant-Llms` has the expected value | — | — |
| 7 | `file` | A file is in the way | `llms.txt` only: a file named `llms.txt` exists in the site folder | the file's path and date | "The web server answers with that file and never asks WordPress. Delete or rename it, or switch off the llms.txt feature of the plugin that wrote it. This plugin does not change files it didn't make." |
| 8 | `other` | Something else is answering | status 200 without the header | — | "Another plugin, a cache or the server answers this address first. If another plugin makes an llms.txt, use one of the two: switch that feature off there, or switch this one off." |
| 9 | `not_found` | Not reachable | any other status | the code | "The request did not reach WordPress, or was refused. Check the rules of your security and caching plugins for .txt and .md addresses, then your host's." |

robots.txt:

| # | State | Shown as | When | Detail | Fix shown |
| --- | --- | --- | --- | --- | --- |
| 1 | `off` | Off | no bot is ticked | — | — |
| 2 | `unchecked` | Not checked | no check since the ticks last changed | — | Check live files |
| 3 | `failed` | Could not check | as line 5 above | the error or the code | as line 5 above |
| 4 | `live` | Live | status 200, and the answer contains the line `# BEGIN Performant LLMs.txt` followed, before `# END Performant LLMs.txt`, by a `User-agent:` line for every ticked bot and the line `Disallow: /` | the ticked tokens that also have a `User-agent:` line outside the block, if any | when the detail isn't empty: "robots.txt also has rules for <tokens> from somewhere else. Crawlers combine both." |
| 5 | `not_root` | Not at the root | the home path is not `/` | the root address | "Crawlers read robots.txt only at <root address>, which this WordPress does not answer. Add these lines there:" and the block |
| 6 | `file` | A file is in the way | a file named `robots.txt` exists in the site folder | the file's path | "The web server answers with that file, so WordPress's robots.txt is never used. Add these lines to it:" and the block |
| 7 | `missing` | Rules not found | anything else | the status code | "Another plugin or the server makes robots.txt and leaves these rules out. Add these lines there:" and the block |

Pasting the block by hand into a file makes the next check `live` (line 4 comes before 5 to 7). The llms.txt tab also shows the `file` fix, without any request, whenever a file named `llms.txt` exists in the site folder, so the owner sees it before switching on. Out of scope: checking from outside the site; checking more than one copy; scheduled checks.
- [ ] Given `llms.txt` on and the lab answers 200 with `X-Performant-Llms: llms`, when the check runs, then exactly one request was made, to `<home URL>/llms.txt`, and the state is `live`.
- [ ] Given all three features on and at least one listed post, then exactly three requests are made, in the order above, and the event log has three entries.
- [ ] Given the lab answers for each of lines 5 to 9 of the first table and 3 to 7 of the second, then the state, detail and fix are that line's.
- [ ] Given copies on and no listed post, when the check runs, then no request is made for a copy, the copies' state is `empty`, the status header is amber: "Markdown copies are on, but no page is listed.", and `wp performant-llms check` does not exit 1 because of it.
- [ ] Given a file `llms.txt` in the lab's site folder and a 200 answer without the header, then the state is `file`, not `other`, and the file on disk is unchanged.
- [ ] Given `robots.txt` in the site folder that contains the block for the two ticked bots, then the state is `live`.
- [ ] Given a fresh activation, a visit to every tab and a post published, then no request was made (Must never 4 and 5).
- [ ] Given a state of `live` for `llms.txt`, when the switch is turned off and on again, then the stored state is `unchecked`.

**F7 Reads.** Code: `Reads`, `Bots`. After `Responder` answers a GET for the file or a copy with 200 or 304, it calls `Reads::record( $kind, $post_id, $status )`. `Bots::match()` returns the first listed bot, in the table's order, whose `ua` appears in the request's `User-Agent` header, letter case ignored; bots without a `ua`, a missing header, or no match: nothing is written. Otherwise one row is inserted into `{prefix}perfllms_reads`: the time (UTC), the bot's key, `llms` or `md`, the post's ID (0 for the file) and the status. When the new row's `id` is a multiple of 500, one more query deletes the rows whose `id` is at most that `id` minus the cap, so the table never holds more than the cap plus 500 rows. The cap is 10,000 (filter `perfllms_max_reads`). Rows older than 30 days are deleted once a day by the refresh (F2). HEAD requests are not counted. If the table is missing, `record()` does nothing.

The Reads tab (rendered by the server) has a period choice, 7 or 30 days (default 30), and two tables:
- **By bot:** one row for each of the 15 listed bots that has a `ua`, also when it has no reads: bot, operator, group, reads of `llms.txt`, reads of copies, last read. Most reads first (the two numbers added), then the table's order.
- **Most-read copies:** the 20 posts with the most copy reads in the period, most first, then the latest read first: title (a link to the page; "(deleted page <ID>)" when it is gone), reads, number of different bots, last read.

Under the tables, always: "A bot is recognised by the name it sends, which anyone can copy. Google and Apple use their ordinary crawlers for AI as well, so their reads can't be told apart and are not counted. Reads answered by a cache or CDN in front of WordPress never reach the plugin." Empty state, shown in place of both tables when the period has no row: "No listed AI bot has read llms.txt or a copy in this period." Out of scope: visits to ordinary pages; charts; export from the screen (WP-CLI has it); IP addresses.
- [ ] Given `llms.txt` is published, when it is requested with the user agent `Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.4; +https://openai.com/gptbot`, then one row exists with bot `gptbot`, kind `llms`, post 0, status 200.
- [ ] Given a request with a browser's user agent, or with none, then no row is written.
- [ ] Given the 15 `ua` values, then none is contained in another, and a user agent containing each one matches that bot's key.
- [ ] Given 3 reads of `/hello-world.md` by `ClaudeBot` and 1 by `PerplexityBot`, then the By bot table shows 3 and 1 copy reads on those rows and 0 on the 13 others, and Most-read copies shows "Hello world" with 4 reads and 2 bots.
- [ ] Given `perfllms_max_reads` filtered to 1,000 and 1,499 rows with ids 1 to 1,499, when the next read is recorded with id 1,500, then 1,000 rows remain, ids 501 to 1,500.
- [ ] Given rows 31 days old, when the refresh's daily trim runs, then they are gone and rows 29 days old remain.
- [ ] Given any stored row, then the table has no column that holds an IP address or user-agent text (Must never 6).

**F8 Screen, WP-CLI, status.** Code: `Admin\Screen` (CORE C3), `Rest`, `Status`, `Cli`. Settings → LLMs.txt, one screen, rendered by the server and reloaded after an action:
- **Status header** (`Status`), above the tabs: the first matching line, top to bottom. "On" is as defined in the words above.

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the reads table could not be created | "The plugin's table could not be created: <database error>. Reads are not counted; everything else works." | creation succeeds (tried again on each visit to the screen) |
| red | permalinks are Plain while `llms.txt` or copies are on | "Permalinks are set to Plain, so WordPress never receives requests for llms.txt or .md addresses." + the `plain` fix | the structure changes (read live) |
| amber | the last build failed | "The last rebuild failed: <error>. The earlier file is still in place."; when the file is held: "The last rebuild failed: <error>. llms.txt is not answering until a rebuild succeeds." | a build finishes |
| amber | a feature that is on has the state `file`, `other`, `not_found`, `failed`, `missing` or `not_root` (the first such feature, in the order `llms.txt`, copies, bot rules) | "<llms.txt / Markdown copies / The AI bot rules> is not live: <state as shown>." + that state's fix | a check stores `live`, or the feature is switched off |
| amber | the link cap was reached (F2) | "llms.txt is at its limit of <cap> links, so some pages may not be listed." + fix (F2) | a build ends without reaching the cap |
| amber | `llms.txt` is on and the file has no entry | "llms.txt lists no page." + "Choose post types on this tab, or publish a page." | a build lists at least one |
| amber | copies are on and their state is `empty` | "Markdown copies are on, but no page is listed." + the `empty` fix | a post is listed (read live) |
| amber | a feature that is on has the state `unchecked` | "Not checked since the last change." + Check live files | a check runs |
| green | at least one feature is on (so, by the lines above, every feature that is on is `live`) | one sentence per feature that is on: "llms.txt is live with <n> pages, built <date>." "Markdown copies are live." "<k> AI bots are asked to stay away." | — |
| grey | no feature is on | "Nothing is published yet. Build a preview of llms.txt, or choose which AI bots may crawl." | — |

Each state's fix ends with a "Learn more" link from the single map `Status::GUIDES`; a state with no guide yet shows no link, and a test asserts every link in the map is on `performantweb.com`.
- **Buttons beside the header:** Check live files (F6). A running build shows its progress (posts read, from `GET /status`) and Cancel.
- **llms.txt tab:** the switch (F3), the file in a read-only box with its build date and Rebuild now (F2), the summary field, the post type ticks, "Links per section", the left-out box (F1), and the note about a file in the way (F6).
- **Markdown copies tab:** the switch, an example address, its live state (F4).
- **AI bots tab:** F5, with the block and its live state.
- **Reads tab:** F7.
- **Foot of the screen, every tab:** "Keep data when the plugin is deleted" (off), and Copy diagnostics (CORE C8), also in Site Health → Info: which features are on, each live state with its time, the file's entries, build date and whether the cap was reached, the chosen post types, the number of left-out pages, the ticked bots' keys, the number of read rows, whether permalinks are Plain, which SEO plugin was detected, and whether a file named `llms.txt` or `robots.txt` exists in the site folder. No address beyond the home URL's scheme and host, and no page titles.

WP-CLI (a person at the shell counts as the owner for Must never 4 and 5):
- `wp performant-llms status [--format=table|json]`: one row per feature; columns `feature` (`llms`, `markdown`, `robots`), `on`, `state`, `detail`, `checked`.
- `wp performant-llms build`: runs a build to its end in the CLI process, with a progress bar, and prints the number of entries.
- `wp performant-llms check`: runs the live check and prints the `status` table.
- `wp performant-llms explain <address or ID>`: prints the F1 reason for that page.
- `wp performant-llms reads [--days=7|30] [--format=table|json|csv]`: the By bot table; columns `bot`, `operator`, `group`, `llms_reads`, `copy_reads`, `last_read`.
- `wp performant-llms cleanup --network`: removes the plugin's data from every site of a network, 100 sites at a time (§14).
- Exit codes: 0 when the command finished (`status` and `reads` always; `explain` when the reason is `listed`; `check` when every feature that is on is `live` or `empty`, or none is on). 1 when `build` failed or another build is running; when `check` found a feature that is on in any other state; when `explain` gave any reason but `listed`. 2 for a wrong argument.

- [ ] Given a subscriber or a logged-out request, then the screen and every REST route answer 403 or 401.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given a fresh activation, then the header is grey, the menu has exactly one new entry (Settings → LLMs.txt), and no notice appears on any other screen.
- [ ] Given `wp performant-llms reads --days=7 --format=csv`, then the output is valid CSV with the six columns and 15 rows.
- [ ] Given a draft whose ID is 42, then `wp performant-llms explain 42` prints `status` and exits 1; given a published, listed page at `/about/`, then `wp performant-llms explain https://example.test/about/` prints `listed` and exits 0.
- [ ] Given 10,500 read rows, then the Reads tab renders within §10.

## 9. Design

- **Components** (21, one job each; CORE excluded): `Listed` (the F1 tests and the batch query), `SeoPlugins` (noindex and description from Yoast SEO and Rank Math), `LlmsTxt\Builder` (posts to the file's text), `LlmsTxt\Store` (the stored file, its counts and the out-of-date flag), `Changes` (the hooks that flag the file and tidy the left-out list), `Router` (matches a request to the file or a copy), `Responder` (sends a text answer: headers, 304, HEAD), `Markdown\Renderer` (a post's HTML as a logged-out visitor, and the copy around it), `Markdown\Converter` (HTML to Markdown), `Bots` (the bundled list; matching a user agent), `Robots\Rules` (the block in robots.txt), `LiveCheck` (the three requests and their states), `RobotsCheck` (the robots.txt address, its answer's states and fixes), `Reads` (the read rows: record, trim, the two tables' queries), `Jobs` (the build job and the refresh, on CORE C5), `Admin\Screen` (the four tabs and their actions), `Rest` (the routes), `Status` (the status header, the guide map), `Status\Fields` (the diagnostics block's Plugin fields and the Site Health info), `Cli`, `Lifecycle` (activation, migrations, per-site tables, uninstall).
- **CORE:** C1, C2, C3, C4, C5, C6, C7, C8, C12. How CORE reaches this repo is settled when the repo is created. It is our own code under this plugin's namespace, built inside this repo under `src/Core/` (no shared core package exists yet; CORE.md, Packaging). There is no third-party library and no bundled data file; the bot list is a PHP constant.
- **Table** `{prefix}perfllms_reads`, cap 10,000 rows plus at most 500 (`perfllms_max_reads`), 30 days:

| Column | Type | Values |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED, auto-increment, primary key | |
| `read_at` | DATETIME (UTC) | |
| `bot` | VARCHAR(24) | a key of the F5 table |
| `kind` | VARCHAR(4) | `llms`, `md` |
| `object_id` | BIGINT UNSIGNED | the post's ID; 0 for the file |
| `status` | SMALLINT | 200, 304 |

Indexes: (`read_at`), (`bot`, `read_at`), (`kind`, `object_id`).

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| `llms.txt` on or off | option `perfllms_llms_on` (autoload on) | 0 | yes unless "Keep data" |
| Markdown copies on or off | option `perfllms_md_on` (autoload on) | 0 | yes unless "Keep data" |
| Schema version | option `perfllms_db_version` (autoload on; CORE C12) | set on activation | yes |
| Settings: `types`, `per_section`, `summary`, `left_out`, `blocked`, `keep_data` | option `perfllms_settings` (autoload off, one JSON object, through CORE C2) | `["page","post"]`, 100, empty, empty, empty, off | yes unless "Keep data" |
| The file: body, build time, entries per type, total, cap reached, links point to copies, held | option `perfllms_file` (autoload off) | none until the first build | yes unless "Keep data" |
| Run state: the out-of-date flag, `build_error`, the day of the last trim, the three live states with detail and time, a table-creation error | option `perfllms_state` (autoload off, one JSON object) | empty | yes |
| Build progress, the partial text, the refresh's schedule | CORE C5 | none | yes |
| Read rows | table `{prefix}perfllms_reads` | empty | yes unless "Keep data" |
| Event log (build failures, live-check requests) | CORE C6, 30 days, cap 1,000 | empty | yes unless "Keep data" |
| Network cleaned (multisite only) | network option `perfllms_cleaned` | not set | yes |

No transient, post meta, user meta or file is created.

- **REST**, under `performant-llms/v1`, all `manage_options` with the REST nonce; errors use CORE C4's shape. The tabs are rendered by the server; the routes are for actions and progress. A call that started a build answers 202; every other successful call 200.

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /build` | starts a build | 409 `perfllms_busy` |
| `POST /build/cancel` | stops the running build; the earlier file stays | 200 even when none runs |
| `GET /status` | the build's progress, the status header, the three live states | — |
| `POST /llms` (`on`; optional `types`, `per_section`, `summary`) | saves them; starts a build when a file exists, unless the only change is `on` becoming false; a switch change sets the `llms.txt` live state to `unchecked` and adds or removes the refresh's schedule | 400 `perfllms_invalid` (an unknown or non-public post type, `per_section` outside 1 to 1,000, `summary` over 300 characters); 409 `perfllms_no_file` and 409 `perfllms_plain_permalinks` when `on` is true |
| `POST /markdown` (`on`) | the switch; starts a build when `llms.txt` is on; sets the copies' live state to `unchecked`; adds or removes the refresh's schedule | 409 `perfllms_plain_permalinks` when `on` is true |
| `POST /bots` (`blocked`) | stores the ticked keys; sets the robots.txt live state to `unchecked` | 400 `perfllms_unknown_bot` |
| `POST /left-out` (`page`: an address or a post ID) | adds that post to the list; starts a build when a file exists | 400 `perfllms_not_found`; 409 `perfllms_left_out_full` |
| `DELETE /left-out/<id>` | puts the post back; starts a build when a file exists | 404 `perfllms_not_left_out` |
| `POST /check` | runs the live check in this request (15 seconds at most) and returns the three states | — |
| `POST /settings` (`keep_data`) | the Keep data box | — |

"Starts a build" during a running build means: flags the file out of date instead, so that one more build follows the running one when it finishes (F2).

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfllms_is_listed( bool $listed, WP_Post $post )`; `perfllms_entry( array $entry, WP_Post $post )` with the keys `title`, `url`, `note` (cleaned, not yet escaped or cut: F2 step 4), or `null` to drop it; `perfllms_file( string $text )`; `perfllms_markdown( string $markdown, WP_Post $post )`; `perfllms_max_links`; `perfllms_max_reads`; `perfllms_capability`. Action: `perfllms_built( array $counts )`, after each finished build; `$counts` has the keys `built` (the build time, UTC), `types` (post type name → number of entries), `total`, `capped` (bool) and `copies` (bool: the links point to copies).
- **Admin UI.** One submenu, Settings → LLMs.txt (STANDARDS N2). Empty, loading and error states are in each flow of §8. One small script on our screen only: it sends each action to its REST route, shows a refusal's text beside the control and reloads the screen on success; it also shows build progress, runs the check after a save, and works the Copy buttons. There are no other action handlers (no `admin-post`, no `admin-ajax`). No dashboard widget, no admin-bar item, no notice outside the screen, nothing added to the post editor or the posts list in v0.1.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Listed.php` | F1, F2, F4 | administrator |
| `src/SeoPlugins.php` | F1, F2 | administrator |
| `src/LlmsTxt/Builder.php`, `Store.php` | F2, F3 | administrator |
| `src/Changes.php` | F2, F1 (a deleted post leaves the list) | administrator, editor (publishing) |
| `src/Router.php`, `src/Responder.php` | F3, F4 | logged-out visitor, administrator |
| `src/Markdown/*` | F4 | logged-out visitor, administrator |
| `src/Bots.php` | F5, F7 | administrator |
| `src/Robots/Rules.php` | F5 | administrator, logged-out visitor |
| `src/LiveCheck.php`, `src/RobotsCheck.php` | F6 | administrator |
| `src/Reads.php` | F7 | administrator, logged-out visitor (a bot) |
| `src/Jobs.php` | F2, F7 (the trim), F8 (Cancel) | administrator |
| `src/Admin/Screen.php` | F8, and the tabs of F1 to F7 | administrator, subscriber (refused) |
| `src/Rest.php` | F8 and every action of F1 to F6 | administrator, subscriber and logged-out (refused) |
| `src/Status.php` | F8, F2, F6 (the header conditions) | administrator |
| `src/Status/Fields.php` | F8 (the diagnostics block, Site Health info) | administrator |
| `src/Cli.php` | F8 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

## 10. Performance budget

"Queries of ours" are counted from `SAVEQUERIES` by a test on the request named in each row: a query is ours when its call stack passes through a class of `Performant\LlmsTxt` and not through `url_to_postid()`, `get_post()` or the `the_content` filter (the queries WordPress makes to find or render a post). The front-end row is the QUALITY.md §5 comparison of all queries, active against inactive.

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page (active vs inactive), every feature on | +0 queries, and no script, style, markup or header of ours (PR gate); time recorded, judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| A request for `llms.txt` | at most 3 queries of ours (the file, the read row, the trim on every 500th row) | a test on that request |
| A request for a copy | at most 4 queries of ours (the settings, the SEO plugin's value, the read row, the trim); at most 512 KB of HTML converted; a 304 or HEAD answer renders nothing | a test on that request |
| A request for robots.txt | at most 1 query of ours (the settings) | a test on that request |
| Saving a post | at most 2 queries of ours (read the run state; write it when the file was not already flagged), no HTTP request, nothing scheduled (PR gate); deleting a post for good: at most 4 | a test on the save request |
| Build batch | 200 posts or 20 seconds, whichever comes first | job runner test |
| A refresh run with nothing to do | 1 query of ours | job runner test |
| The live check | at most 3 requests to the site itself, 5-second timeout each | lab test |
| Our screen, any tab | 8 queries of ours or fewer on the product fixture `tests/fixtures/reads` (10,500 read rows, 1,000 left-out pages, a 2,000-entry file); under 300 ms server time (nightly) | the fixture seeds the table and options directly |
| Admin script | 10 KB gzipped or less, loaded on our screen only | build check |
| Autoloaded options | the three autoloaded values together under 100 bytes, counted as value lengths | autoload test (STANDARDS §4.3) |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix (WordPress oldest-supported, most-common, newest).
- Runs alongside the factory conflict set, plus: Yoast SEO and Rank Math (noindex and descriptions are read from them, F1; if either makes its own `llms.txt`, the live check says which one is answering); Website LLMs.txt (both active: no fatal error, and the live check reports `file` or `other`); LiteSpeed Cache (page caching in front of `llms.txt`, the copies and robots.txt); Elementor (a page built with it has a copy with its headings and text, nightly); WooCommerce (products can be chosen as a post type).
- Multisite: supported, each site on its own: its own switches, settings, file, read table and bot rules. On a network with sub-folders, a site's file answers under its own path (`/shop/llms.txt`), which the proposal allows (§16), and its bot rules show the `not_root` state except on the main site. The table for a new site is created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` creates it the first time our screen is opened or one of our WP-CLI commands runs on that site (never on a front-end page load; until then nothing is on, so nothing needs the table). No network screen in v0.1.
- Editors: block and classic; nothing is added to either. Copies are made from the rendered content, so blocks, shortcodes and page builders that work through `the_content` are covered without an integration.
- Permalinks: any structure except Plain (F3, F4).

## 12. Tests that prove it

**The llms lab.** The sandbox has no network, so a dev-only mu-plugin provides: fixed posts for every reason of F1; a `the_content` filter that hides one page's content from logged-out visitors; an HTML and expected-Markdown pair for every row of the F4 table (`tests/fixtures/markdown/`); a user-agent string for each of the 15 bots that have a `ua`; a temporary site folder (through the dev-only filter `perfllms_site_folder`) where `llms.txt` and `robots.txt` files can be placed; a switch that makes the build's query fail with a database error; and, through `pre_http_request`, recorded answers for the three live-check addresses: 200 with and without the header, 404, 403, 500, a redirect, 401, a timeout, and robots.txt with the block, without it, and with a ticked token in a second group. No outside host is ever called, in CI or anywhere else.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1 | org pain suite `no-nags.spec`, `menus.spec` | no notice outside our screen; exactly one menu entry |
| P2, Must never 5 | outbound-request logger; Playwright `fresh-install.spec`; `bin/check` string scan | every flow works with no account or key field anywhere; no request to any host but the site itself in any suite; no script or cookie of ours on a front-end page |
| P3, F5, F6 | Playwright `bots.spec`, `live-check.spec` | every bot row shows what it changes; every state of F6 shows its cause and fix |
| P4, F3 | perf job; PHPUnit `RouterTest` | +0 queries on front-end pages with every feature on; the budgets of §10 for the file, a copy and robots.txt |
| P5, Must never 7 | PHPUnit `LiveCheckTest`; conflict suite with Website LLMs.txt | a file in the site folder gives `file` and is byte for byte unchanged after every flow; no fatal with the other plugin active |
| P6, Must never 1 | PHPUnit `ListedTest`, `Markdown/RendererTest`; Playwright `copies-private.spec` | drafts, scheduled, private, password-protected, left-out and noindex posts are in no file and have no copy, for a logged-in administrator too; the lab's hidden content is not in the copy |
| P7, Must never 2 | PHPUnit `Robots/RulesTest` | for every subset of ticks tested (none, one, two, all 17) the output is the earlier text plus the block; no `User-agent:` line names a token outside the list; nothing already there is changed |
| Must never 3 | PHPUnit `StringsTest` | no string or readme line contains "guarantee", "boost" or "rank higher"; the AI bots tab always shows the "request, not a lock" text |
| Must never 4 | Playwright `fresh-install.spec` | after activation `/llms.txt` and a post's `.md` address answer 404 and robots.txt is unchanged |
| Must never 6 | PHPUnit `ReadsTest` | the table's columns are exactly those of §9; a request with no listed bot writes nothing |
| Must never 8 | large fixture, nightly | a build over 10,000 posts stays inside the batch budget; a 4 MB page converts 512 KB; the read table never exceeds its cap plus 500 |
| F1 | PHPUnit `ListedTest`, `SeoPluginsTest` | the F1 table in order; the left-out list's cap and messages |
| F2 | PHPUnit `LlmsTxt/BuilderTest`, `ChangesTest`; job runner test | the exact file of the first F2 criterion; section limits, the cap, escaping; the flag and the refresh |
| F3 | PHPUnit `RouterTest`, `ResponderTest` | 200, 304, HEAD, sub-folder home, the two 409 answers |
| F4 | PHPUnit `Markdown/ConverterTest` (every fixture pair), `RendererTest`; Playwright `copies.spec` | the exact copy of the first F4 criterion; every row of the conversion table |
| F7 | PHPUnit `BotsTest`, `ReadsTest` | matching, the trim arithmetic of F7, the 30-day trim, both tables' numbers |
| F8 | Playwright `screen.spec`, `permissions.spec`; PHPUnit `StatusTest`, `RestTest`, `CliTest` | the status-header table in order; 401, 403, 400 and 409 answers; exit codes |
| §14 | upgrade and uninstall suites (CORE C12, C14); multisite group | the leftover scan is empty after uninstall; with "Keep data" the options, table and log named in §14 remain and nothing else |

Edge cases to test, each with its expected result: a site in a sub-folder (the file and copies answer under the home path; robots.txt state `not_root`); a home URL on `http` (addresses in the file are `http`); a post title with `[`, `]`, `&` and an emoji (escaped and UTF-8 in the file); a post with no title (its entry's text is the address's path); a page whose content is empty (the copy has the title and the Source line only); nested lists three deep and a table with a `|` in a cell (per the conversion table); a paged post (the whole content in one copy); a post whose slug changes (the old `.md` address gets 404 once WordPress no longer resolves it, the new one answers, and the file has the new address after the refresh); permalinks changed to Plain while features are on (the red status line; the addresses stop answering); two requests for `llms.txt` during a build that is not the first after switching on (both get the earlier file); the job runner on Action Scheduler and on plain WP-Cron (the same file); an object cache (Redis) in front of the options (the same answers).

## 13. Privacy, security and outside connections

- **Requests made by the site:** only the live check (F6): at most three GET requests to the site's own addresses, when the owner presses Check live files, saves a switch or the bot ticks on our screen, or runs the CLI command. Nothing else, ever: no outside service, no AI service, no list download, no update check of our own. The readme's "External services" section says there are none.
- **What the plugin makes public,** only after the owner switches each on: `llms.txt` (titles, addresses and one-line notes of listed posts), a Markdown copy of each listed post (the same content a logged-out visitor can read on the page), and the block in robots.txt. The readme says so in these words.
- Nothing is ever sent to us. No account, no card, no email address anywhere in the plugin. No AI feature (STANDARDS N5).
- **Personal data:** none stored. A read row holds a time, a bot's key, a kind, a post ID and a status: no IP address, no user-agent text, no visitor. No exporter, eraser or privacy-policy text is needed, and none is registered.
- **Security beyond STANDARDS §3:** an address typed into "Leave out" or `explain` is only resolved with `url_to_postid()` (or looked up as an ID), never requested. The live check's addresses are built from the home URL alone, so no input can point it elsewhere. Robots.txt tokens come from the constant list, never from input. The file is sent as `text/plain` and copies as `text/markdown`, both with `nosniff`, so a browser never runs them as a page. The converter drops scripts and keeps only `http`, `https`, `mailto` and `tel` links. Copies are rendered with no user logged in, so content hidden from visitors through `the_content` never reaches one (the limit is in Must never 1).

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the reads table and sets `perfllms_db_version` (failure shows on our screen, never a fatal); makes no request and shows no notice. On a first activation (no `perfllms_llms_on` option exists yet) it schedules nothing and makes nothing public. An activation that finds a switch on, or a bot ticked (a reactivation, or a reinstall after "Keep data"), does what "On reactivation" says below.
- **Upgrade:** versioned, idempotent migrations keyed on `perfllms_db_version` (CORE C12); v0.1 is the first version. A plugin update may add bots to the list; a new bot is never ticked by an update.
- **Deactivate:** stops the jobs and removes the refresh's schedule. Keeps every option, the file and the read rows. While deactivated nothing answers at `llms.txt` or the `.md` addresses, and the block is not in robots.txt. On reactivation the switches are as they were: the copies and the robots.txt block answer again at once; `llms.txt` answers again after one build, because the stored file is marked held (F3) and flagged out of date, and the refresh's next run builds it. The three live states are set to `unchecked`, and the refresh is scheduled if `llms.txt` or copies are on.
- **Uninstall:** removes every option, the table, the event log and the scheduled jobs. With "Keep data" ticked, the two switches, the settings, the file, the read rows and the event log stay; the run state, job state and schema version go.
- **Multisite:** as §11. Uninstall walks the network's sites 100 at a time in the request WordPress gives it. For a network too large to finish that way, the readme says to run `wp performant-llms cleanup --network` first: it does for each site what uninstall does (honouring that site's "Keep data"), then sets the network option `perfllms_cleaned`. While that option is set, no table is created on any site and uninstall skips the walk; uninstall deletes the option, and activating the plugin again clears it.

## 15. Open questions

1. **The copy's address for a page without a file name.** The proposal's wording on this could not be read clearly on 2026-12-19 (its page showed the same form twice where two were meant). v0.1 uses the permalink without its final slash plus `.md`, and `/index.md` for the front page. *The developer reads the proposal's current text before the first F4 issue; if it names another form, `Router` also answers that form and `llms.txt` links to the proposal's.*
2. **How to read a post's noindex setting and description from Yoast SEO and Rank Math, and how to tell each is active.** *Settled in milestone 5 (the plugins could not be installed in the developer's sandbox, so these are the planner's values, to be checked against each plugin's source when it can be read; `SeoPlugins`, with a test per plugin that simulates the stored values).* Active: `defined( 'WPSEO_VERSION' )`, `defined( 'RANK_MATH_VERSION' )`. Yoast SEO noindex: post meta `_yoast_wpseo_meta-robots-noindex` (`1` noindex, `2` indexed, else option `wpseo_titles` key `noindex-<type>`); description: `_yoast_wpseo_metadesc`. Rank Math noindex: post meta `rank_math_robots` (array holding `noindex`), when empty option `rank-math-options-titles` `pt_<type>_robots` if `pt_<type>_custom_robots` is `on`, else `robots_global`; description: `rank_math_description`. A description holding a replacement variable (`%%…%%`, `%…%`) is not used. Either plugin saying noindex means noindex; Yoast's description comes first. `Listed::batch()` primes the batch's post meta in one query when either plugin is active.
3. **The exact user-agent strings of Anthropic's three bots.** The operator's page names the tokens but the strings were not read. F7 looks for the token itself. *The developer confirms each `ua` against the operator's page or a recorded request in milestone 4; a bot whose name is not found in a request is simply not counted.*
4. **`WP_HTML_Tag_Processor` at WordPress 6.8.** `next_token()` exists since 6.5.0 and scans without building a tree (reference page, read 2026-12-19); the versions of `get_token_type()`, `get_token_name()`, `get_modifiable_text()` and `is_tag_closer()`, and whether ordinary text comes back decoded, were not visible on the page. *The developer confirms them in core's source at the floor before the first `Converter` issue.*
5. **When WordPress itself answers robots.txt.** The reference page for `do_robots()` does not say that a physical file or a sub-folder install stops it. F6 does not depend on the answer, because the check reads the live address. *The developer confirms the wording of the `file` and `not_root` fixes against core's behaviour in the sandbox.* Confirmed 2026-12-24 on the dev stack (Apache, WordPress at the site root): with a `robots.txt` in the site folder, the server answers with that file and WordPress's `do_robots()` does not run, so the `file` sentence is accurate; with `home` set to `/sub`, `/sub/robots.txt` and `/robots.txt` both get WordPress's 404 page, `do_robots()` does not answer, and the `not_root` sentence is accurate. No wording changed.
6. **What `url_to_postid()` returns for a post that is not published, and for the page set as the posts page.** Not confirmed from documentation. The flows are written so that either answer gives the same result: an unpublished post is named by its ID (F1), its `.md` address gets WordPress's 404 either way (F4), and the posts page is never listed (F1). *The developer notes core's actual behaviour in the `Listed` tests; no behaviour of the plugin changes with it.*

## 16. Sources

- Website LLMs.txt: https://wordpress.org/plugins/website-llms-txt/ (version 8.6.5, installs, ratings by star, requirements, features, FAQ, changelog 8.4.0 to 8.6.5, no paid tier; page copy of 2026-12-18, read 2026-12-19). Last-updated 2026-12-01 from factory `research/performant-llms-txt.md` (API, 2026-12-06).
- GEO Plugin by Squirrly SEO: https://wordpress.org/plugins/squirrly-seo/ (version 14.2.18, installs, ratings by star, features, account requirement, outside services; page copy of 2026-12-19). Last-updated 2026-12-04 from the factory research.
- GetGenie: https://wordpress.org/plugins/getgenie/ (version 4.6.2, installs, ratings by star, features, licence key, free word credit; read 2026-12-19). Last-updated 2026-11-22 from the factory research.
- ThinkRank SEO: https://wordpress.org/plugins/thinkrank/ (version 2.27.0, installs, ratings by star, free and paid features, outside services; page copy of 2026-12-16, read 2026-12-19). Last-updated 2026-12-02 from the factory research.
- Low-star review themes and the linked reviews: factory `research/performant-llms-txt.md` (55 reviews, 2026-12-06). The five reviews linked in §3 were opened on 2026-12-19 for their plugin and date.
- The `llms.txt` proposal, version 2.1 (the file's place and format; sub-path files; Markdown versions of pages; links should lead to content a language model can read): https://llmstxt.org/ and its changes page https://llmstxt.org/changes.html (version 2 of August 2026 dropped the special meaning of an "Optional" section and added the `rel="alternate" type="text/markdown"` hint; version 2.1 of November 2026 allowed relative links, a `Base URL:` line and a summary under each section heading). Read 2026-12-19.
- OpenAI's crawlers (GPTBot, OAI-SearchBot, ChatGPT-User: purposes, user-agent strings, about 24 hours for a robots.txt change to take effect in search, a published file of IP ranges for each bot): https://developers.openai.com/api/docs/bots (read 2026-12-19).
- Anthropic's crawlers (ClaudeBot, Claude-SearchBot, Claude-User: purposes, what blocking each does, robots.txt honoured; a training-preference signal based on the IETF `aipref` draft honoured since 2026-10-30, with rules naming ClaudeBot taking priority; a published file of IP ranges): https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler (read 2026-12-19).
- Perplexity's crawlers (PerplexityBot, Perplexity-User: purposes, user-agent strings, the user fetcher generally ignores robots.txt, up to 24 hours for changes, a published file of IP ranges for each): https://docs.perplexity.ai/guides/bots (read 2026-12-19).
- Google-Extended (a token, not a crawler; training and grounding outside Search; no effect on Search inclusion or ranking; AI features in Search are controlled elsewhere): https://developers.google.com/crawling/docs/google-extended (page copy of 2026-12-18, read 2026-12-19).
- Applebot-Extended (does not crawl; opts content out of training; pages still appear in search results; Applebot's published IP ranges): https://support.apple.com/en-us/HT204683 (read 2026-12-19).
- Meta's crawlers (meta-externalagent, meta-webindexer, meta-externalfetcher: purposes, user-agent strings, the fetcher may bypass robots.txt, up to 24 hours for changes): https://developers.facebook.com/docs/sharing/webmasters/web-crawlers (read 2026-12-19).
- Amazon's crawlers (Amazonbot, Amzn-SearchBot, Amzn-User: purposes, user-agent strings, about 24 hours for changes, Amzn-User may not follow every rule, a published IP list for each): https://developer.amazon.com/amazonbot (read 2026-12-19).
- Common Crawl's CCBot (user-agent string, robots.txt token, an open collection of crawl data, a published file of IP ranges): https://commoncrawl.org/ccbot (read 2026-12-19).
- robots.txt (a crawler obeys the group that names it and uses `*` only when none does; groups naming the same crawler are combined; the longest matching rule wins; `text/plain`, UTF-8): RFC 9309, https://www.rfc-editor.org/rfc/rfc9309 (read 2026-12-19).
- WordPress's robots.txt (the `robots_txt` filter with the text and the site's visibility; `text/plain; charset=utf-8`): https://developer.wordpress.org/reference/functions/do_robots/ (read 2026-12-19).
- WordPress's HTML API (`WP_HTML_Tag_Processor` scans tokens in one pass without building a tree; `next_token()` since 6.5.0; `WP_HTML_Processor` stops on markup it doesn't support): https://developer.wordpress.org/reference/classes/wp_html_tag_processor/ and https://developer.wordpress.org/reference/classes/wp_html_processor/ (page copies of 2026-12-03, read 2026-12-19).

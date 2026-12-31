=== Performant LLMs.txt ===
Contributors: performantweb
Tags: llms.txt, ai crawlers, robots.txt, markdown, ai search
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish llms.txt and Markdown copies of your pages, choose which AI bots may crawl your site, and see which ones read them. No account needed.

== Description ==

Performant LLMs.txt is in development and not yet released.

== Frequently Asked Questions ==

= Which SEO plugins are respected? =

A page that Yoast SEO, Rank Math, SEOPress or All in One SEO marks noindex (on the page or for its whole post type) is left out. Their own descriptions are used in llms.txt, in that order, unless they hold a variable such as %%title%% or #post_title.

= Does it respect WooCommerce and LifterLMS? =

A WooCommerce product whose catalog visibility is "Hidden" (hidden from the shop and from search) is left out, and so is its Markdown copy. A LifterLMS lesson that is not marked free is left out, because a visitor who is not enrolled cannot open it; courses stay listed. LifterLMS memberships on other kinds of page are not read: leave such pages out with the left-out list or the `perfllms_is_listed` filter.

== Changelog ==

= 0.1.0 =
* In development.
* New: Settings → LLMs.txt shows the status, builds a preview of llms.txt and rebuilds it.
* New: when llms.txt is on, it is answered at your home address from the stored file, with 304 and HEAD support.
* New: when Markdown copies are on, every listed page also answers at its address ending in .md, made as a logged-out visitor sees it.
* New: reads of llms.txt and the copies by listed AI bots are counted (a time, the bot and what was read; no IP address or user agent).
* New: the llms.txt tab has a Titles and notes section: give a page its own title and note in llms.txt, for up to 500 pages.
* New: the llms.txt tab has an Extra sections editor: up to 5 hand-written sections of 50 links, also to other sites. They become public in llms.txt; the plugin never visits the addresses.
* New: the llms.txt tab can build a preview of llms-full.txt, the text of the listed pages in one file, up to 1 MB. Nothing is published yet; the preview is shown in a read-only box.
* New: the llms.txt tab has a switch to publish llms-full.txt at your home address. It becomes public, with the text of every listed page, and stays current when llms.txt is off.
* New: the status line, the llms-full.txt box, `wp performant-llms status` and the diagnostics show whether llms-full.txt really answers, like llms.txt.
* New: the live check also asks for llms-full.txt when it is on (a fourth request to your own site), and remembers the answer.
* New: a category, tag or other term that Yoast SEO, Rank Math, SEOPress or All in One SEO marks noindex (on the term or for its whole taxonomy) is left out of the Archives section.
* New: the llms.txt tab has an Archives part: tick taxonomies (category by default) to list their terms, and the posts page, in one Archives section. They become public in llms.txt.
* New: the llms.txt tab sets the summary, post types and links per section, and leaves pages out of the file.
* New: the AI bots tab has one tick per listed AI bot, in three groups, with what each operator says and a link to its page. Ticked bots are asked to stay away in robots.txt; it is a request, not a lock.
* New: `wp performant-llms` has status, build, check, explain, reads and cleanup --network, with exit codes for scripts.
* New: the Reads tab shows which listed AI bots read llms.txt and the copies in the last 7 or 30 days.
* New: the Reads tab and `wp performant-llms reads` count the reads of llms-full.txt by each listed AI bot, in a last column.
* New: pages that Yoast SEO or Rank Math mark noindex are left out, and their descriptions are used in llms.txt (a plain % sign in a description is kept).
* New: noindex and descriptions are also read from SEOPress and All in One SEO, per page and per post type.
* New: WooCommerce products hidden from the catalog and LifterLMS lessons that are not free are left out of llms.txt and the copies (reasons `catalog` and `restricted` in `wp performant-llms explain`).
* New: a switch on the llms.txt tab publishes the file after a fresh build; switching it off keeps the file and stops answering.
* New: Check live files asks your site for its own llms.txt and shows whether it is live, with the cause and fix when it is not; it also runs once after you switch llms.txt on, and stops waiting after three failed status calls or five minutes of building, then shows the real state.
* New: the Markdown copies tab switches the copies on and off, shows an example address and its live state, and checks once after you switch them on; while copies are on, llms.txt links to them.
* New: robots.txt asks the AI bots you tick to stay away, one User-agent line each and one Disallow: /, after any rules WordPress or other plugins add. Nothing is added while no bot is ticked or the plugin is inactive.
* New: Copy diagnostics on every tab, and a Site Health → Info section for the plugin: the environment, this plugin's state, and the last 20 log lines, with no addresses, titles or messages. Nothing is sent anywhere.

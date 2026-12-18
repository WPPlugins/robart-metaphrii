=== RobArt Metaphrii ===

Contributors: robword
Donate link: https://paypal.me/robsnowcreative
Tags: translation, multilingual, language switcher, i18n, localisation
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.3.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Copyright: Copyright © Rob Art | Illustration 2026

Make your WordPress site multilingual — scan strings, manage translations, and show a language switcher to your visitors without touching your theme.

== Description ==

RobArt Metaphrii is a professional WordPress translation and multilingual management plugin. It scans your site for translatable strings, lets you manage translations in a clean interface, and delivers them to your visitors automatically — with a fully customisable language switcher built in.

No page builder lock-in. No external translation services required. Works with any theme.

**String Scanner**

The built-in scanner reads your theme's PHP files, your posts, pages and custom post types (titles, content and excerpts), navigation menus, widgets, image text, and categories, tags and product attributes (with their descriptions), and extracts the translatable strings. A duplicate check skips text it has already found. Run it at any time to pick up new or updated content; existing translations are preserved.

**Translation Editor**

Each string appears as a card with the source text on the left and a textarea per active language on the right. Translations save automatically on blur. Filter by status — Untranslated, Draft, Needs Review, Complete — or search by source text.

**Language Switcher**

A Dropdown switcher, placed anywhere with the `[ramph_switcher]` shortcode, with full design controls for colours, border, radius, flag size and name format. It includes theme reset CSS to prevent bleed-in from your active theme.

**Import and Export**

Export your translation strings as CSV, POT or JSON, as a plain file or compressed (ZIP or GZIP). Import back from CSV, PO/POT or JSON, plain or inside a ZIP or GZIP. Strings are merged — existing translations are not overwritten unless you supply a replacement.

**Google Sheets Workflow**

Export as CSV, open in Google Sheets, use the free GOOGLETRANSLATE formula to fill translations in bulk, paste values, download, and import back. The Converter panel includes a step-by-step tutorial.

**Cookie Persistence**

The visitor's language choice is saved in a cookie and restored on their next visit.

= Free Features =

* Translate your site into as many languages as you like
* Scan theme files, posts, pages, custom post types, menus, widgets, image text, and categories, tags and product attributes for translatable strings
* Manual translation editor with status tracking (Untranslated → Draft → Needs Review → Complete)
* Dropdown language switcher
* Search-engine friendly: hreflang links, language-aware canonical URLs, and a sitemap per language in WordPress's built-in sitemap
* CSV, POT and JSON export; CSV, PO/POT and JSON import (plain, ZIP or GZIP)
* Cookie-based language persistence
* Design controls — colours, border, radius, flag size, name format, separator
* Dashboard with translation progress, string type breakdown, scanner status

= PRO Features =

Metaphrii Pro is a separate add-on that extends the free plugin:

* More switcher styles: Inline, Flags Only, Floating Blob and Tabs (docked to the screen edge); Premium adds Inject (into any element on the page)
* Scan JavaScript files, other plugins, ACF fields and page-builder content (Elementor, Beaver Builder and Gutenberg blocks)
* AI auto-translation via DeepL, Google Translate, and OpenAI (provider chain with automatic fallback)
* AI usage tracking per provider with visual progress bars
* Custom CSS editor with live preview (CodeMirror)
* Priority support

== Installation ==

1. Download the RobArt Metaphrii plugin zip file.
2. In your WordPress admin, go to **Plugins > Add New > Upload Plugin**.
3. Choose the downloaded zip file and click **Install Now**.
4. Once installed, click **Activate Plugin**.
5. The setup wizard launches automatically on first activation and walks you through database setup, source language, and first target language.

Alternatively, install via FTP by uploading the `robart-metaphrii` folder to `/wp-content/plugins/` and activating from the Plugins screen.

After activation:

1. Go to **RobArt Metaphrii → Languages** and add your target languages.
2. Run the scanner via **RobArt Metaphrii → Scanner** to detect strings.
3. Translate strings in **RobArt Metaphrii → Translations**.
4. Configure your language switcher in **RobArt Metaphrii → Design**.

== Uninstall ==

When you delete RobArt Metaphrii from the Plugins screen, the uninstall script removes all plugin data from your database, including all strings, translations, language records, and plugin options.

Your posts, pages, and site content are not affected.

== Disclaimer ==

RobArt Metaphrii is provided as-is, without warranty of any kind. Rob Snow / Rob Art | WordPress Development accepts no responsibility or liability for data loss or any damage arising from the use of this plugin. You are solely responsible for ensuring your use of this plugin complies with applicable law in your jurisdiction.

== Frequently Asked Questions ==

= Is RobArt Metaphrii free? =

Yes. The free plugin translates your site into as many languages as you like and includes the scanner, translation editor, Dropdown switcher, and CSV/PO/JSON import and export. Metaphrii Pro is a separate add-on that adds more switcher styles, scan areas, AI auto-translation and Custom CSS.

= What happens if I remove Metaphrii Pro? =

The free plugin keeps working with all your languages and translations. A Pro switcher style shows as the Dropdown until Pro is added again.

= Will translations survive a plugin update? =

Yes. Translations are stored in the database and are not affected by plugin updates.

= What URL strategy is used for language switching? =

Currently query string (`?lang=fr_fr`). Subdirectory routing is planned for a future release.

= Can I translate widget content or menus? =

Yes. The scanner picks up widget text, menu labels, and category, tag and product attribute names and descriptions. Their translations appear on your site alongside post titles, content, excerpts, image alt text and Gutenberg blocks.

= Why does my switcher show a bullet point? =

This is caused by theme CSS bleeding into the switcher list. RobArt Metaphrii includes `!important` resets for this, but some themes may still override them. Add targeted overrides in Appearance → Customize → Additional CSS (or your theme's stylesheet).

= Does Metaphrii translate automatically? =

No. You write or paste translations in the editor, or fill them in bulk with the Google Sheets workflow and import them. AI auto-translation is part of the separate Metaphrii Pro add-on.

== External Services ==

This plugin, as distributed on WordPress.org, does not connect to any external service. The scanner, translation editor, language switcher and translator all run on your own site.

The separate Pro version (sold and downloaded from robart-illustration.eu, not part of this plugin) uses the services below. They are listed here so you know what Pro does before you buy it.

Pro AI translation sends the text you choose to translate, and nothing else, to the provider you configure, using your own API key:

* **DeepL** — `https://api-free.deepl.com` or `https://api.deepl.com` — to translate strings using your DeepL API key. DeepL's terms apply: https://www.deepl.com/en/pro-license
* **Google Cloud Translation** — `https://translation.googleapis.com` — to translate strings using your Google API key. Google's terms apply: https://cloud.google.com/terms
* **OpenAI** — `https://api.openai.com` — to translate strings using your OpenAI API key. OpenAI's terms apply: https://openai.com/policies/terms-of-use

Pro's licence check contacts the Rob Art licence server at `https://robart-illustration.eu` to verify your licence key. It sends the key, the plugin name and your site address when you activate or deactivate a licence, once a day in the last 15 days before a yearly licence renews, and when checking for Pro updates. Privacy policy: https://robart-illustration.eu/privacy-policy/

No visitor data is sent to any service.

== Support ==

For documentation, guides, and FAQs visit the [Help & Documentation](https://robart-illustration.eu/plugins-wordpress-development/help-documentation-wp/) page.

For bug reports or feature requests, please use the support forum on the plugin page or contact us via the [RobArt Metaphrii plugin page](https://robart-illustration.eu/plugins-wordpress-development/robart-metaphrii/).

== Changelog ==

= 1.3.0 =
* Fixed: with the scanner set to front-end only (Backend / Admin strings switched off), admin-only text is now properly left out. The scan was still collecting large numbers of back-office strings — settings pages, importers, payment-gateway and REST code, builder editor screens, internal engine code and the like — from WooCommerce and other plugins, which padded your translation list with text no visitor ever sees. The front-end/back-end filter now recognises these by their location far more thoroughly, so a front-end-only scan is much leaner. WooCommerce in particular drops by roughly four-fifths. Run the scanner again to clear previously collected back-office strings. Note: WooCommerce's own shop, cart and checkout wording is best translated with its official language pack rather than by Metaphrii.
* Added: the scan report now tells you how many back-office strings were filtered out of a front-end-only scan, so nothing is quietly dropped without a count.
* Added (Pro): a "Clean up" tab on the Translations screen. It scores every collected string for how likely it is to be back-office text no visitor sees, pre-ticks the likely ones, and lets you review and remove them in bulk — or restore a file the filter set aside by mistake. Removed strings move to the Orphaned view and can be brought back at any time.
* Added (Pro): an optional "Paint-scan cross-check" on the Scanner screen. When switched on, Metaphrii loads every published page as the logged-in admin — so maintenance or coming-soon mode is no obstacle — and marks each string that appears in the page's rendered HTML as confirmed front-end, so it is kept. It only ever confirms a string is used; it never removes one just because a page did not show it, so your live translations are safe. In Clean up it keeps the confirmed strings and pre-ticks only those the likelihood score also judges to be back-office; anything uncertain is left alone for you to decide. It visits each page once, so it's thorough but slower — yours to turn on when you want it. Note: text that a page builder paints entirely in the browser may not appear in the page's HTML, so such strings are treated as unconfirmed rather than unused.
* Added (Pro): after a paint scan, the Translations screen sorts your strings into tabs so the translation job becomes clear. Untranslated now lists only the strings confirmed to appear on a real page; two new tabs hold the rest — "Maybe" (not seen in the page HTML but possibly text a page builder renders in the browser, kept for review) and "Backend" (admin and editor text no visitor sees, the review-and-remove set). This only sorts the tabs — nothing is deleted and every string is still translatable from any tab. On the Clean up tab the selection now shows the full set size and offers "select all across pages", so a removal can clear the whole Backend set at once rather than one page at a time.

= 1.2.1 =
* Added: categories, tags and product attributes (such as sizes and colours), and their descriptions, can now be translated. The scanner has a new "Categories, Tags & Attributes" option (on by default), and the translations appear on your site in category and tag links, archive titles, product attribute values and the tag descriptions shown on product pages. WooCommerce's own cache of product terms is rebuilt for each visitor, so one visitor's language never shows to the next.
* Added: the type filter on the Translations screen now lists every kind of text Metaphrii collects, with proper names and counts (empty ones greyed out), plus a new "Where it's from" group — Pages, Posts, Products, Media and so on — to see all the text from one kind of content together.
* Fixed (Pro): Beaver Builder translations now appear on your site. Beaver text was scanned but never shown translated. The Beaver editor always shows and saves the original wording.
* Fixed (Pro): the Beaver Builder and WPBakery scans kept only the first text of each kind on a page; every text is now saved. The WPBakery scan also reads elements nested inside each other correctly and no longer picks up CSS class names as text. Run the scanner again to collect the texts that were missed.
* Added (Pro): translated WPBakery text — element settings such as button labels and section titles, and text blocks — is swapped in as each element is drawn. Not yet tested on a live WPBakery install, so WPBakery is not listed as supported yet.
* Changed (Pro): the Page Builders list on the Scanner screen shows only builders tested with Metaphrii: Elementor, Gutenberg Blocks (tested with core blocks, Spectra, Kadence Blocks and GenerateBlocks) and Beaver Builder, with SiteOrigin marked "Soon". WPBakery and Divi were removed until they can be tested.
* Changed: category, tag and attribute strings are labelled "Term #" on the Scanner and Translations screens.
* Fixed: translations brought in through Import Translations now appear on the Draft tab ready to approve. Imported wording was being filed under Untranslated, where the "Select all and approve" bar isn't shown, so a bulk import couldn't be approved without editing each string by hand. Imported strings that have at least one filled translation now move to Draft automatically; empty ones stay Untranslated.
* Fixed: a WooCommerce product's short description (the summary paragraph beside the product image) now shows translated on the front end once its translation is approved. It was being collected and translated but never swapped in, because WooCommerce renders it through its own path rather than the usual excerpt.
* Fixed: the setup wizard no longer keeps a second source language if you go Back and choose a different one — the earlier choice is replaced (or kept as a switched-off translation language if it already had translations). Each wizard step's button now shows a "Saving…" state and resets afterwards, so pressing Back never lands on a stuck button.

= 1.2.0 =
* Added: full per-element translation for Elementor pages. Every widget that holds text is now captured — headings, text editors, buttons, icon boxes, image boxes, icon lists, accordions, tabs, toggles, alerts, testimonials, call-to-action, counters and progress bars — including the title and content of each accordion, tab and list item. Previously only a few widget types were picked up and the rest stayed in the original language.
* Fixed: a rich text block on an Elementor page (for example a privacy policy or terms page) kept its structure when translated. Its paragraphs, headings and bullet or numbered lists are now translated each in place, so the translated page keeps the same layout instead of collapsing into one run of text. Bold, italics and links inside the text are preserved.

= 1.1.9 =
* Fixed: on a site with no scanned strings yet (a fresh install, or after clearing the data), the Import Translations panel on the Converter screen stopped working — the drop zone, browse link and Import File button did nothing. The script that wires up the import controls stopped early when the export button was absent (it only appears once there are strings to export). Importing into an empty site is a normal first step, and it now works reliably.

= 1.1.8 =
* Fixed: a page built with Elementor could show an image (or other non-text block) twice in a translated language. When the stored page content kept an image next to a heading, translating that heading re-inserted the image, so the translated page had a duplicate. Translation now only replaces the words of a heading, paragraph or label and never adds, removes or moves an image, divider or other block — the translated page keeps exactly the same layout as the original.

= 1.1.7 =
* Fixed: completed translations now show on the front end of pages built with Elementor. Elementor draws its widgets straight from its own stored layout, which skipped the plugin's translation step, so an approved translation of an Elementor page still appeared in the original language. The plugin now translates Elementor's rendered output too — headings, paragraphs and labels switch to the approved translation while keeping their original styling and layout.

= 1.1.6 =
* Fixed: importing scanned strings now works on sites behind a web application firewall (such as ModSecurity, Comodo, Cloudflare or Wordfence). Strings that contain HTML — like a <span> or an &ndash; — were being blocked by the firewall before they reached WordPress, so the import failed instantly with no explanation. The scanner now sends the data in an encoded form that firewalls pass through, so these imports succeed.

= 1.1.5 =
* Fixed: the scanner no longer offers code as translatable text. Format strings (sprintf/printf), inline CSS and JavaScript, and HTTP headers were being listed as candidates on sites with page builders such as Elementor; these are code, not wording, and are now filtered out so you only see real on-screen text.
* Fixed: importing scanned strings can no longer be stopped by a single problem string. Each string is now saved on its own, so one that can't be saved is skipped and reported rather than failing the whole batch — the import always finishes.

= 1.1.4 =
* Fixed: importing a very large set of scanned strings is more reliable on servers with a low input limit. Each batch is now smaller, leaving a wide safety margin so a batch can't be cut short, and if a batch ever does fail the import now resumes from where it stopped instead of repeating work already saved.

= 1.1.3 =
* Fixed: on the Scanner results, approving a single group's selected strings no longer sends you away to the Translations page. It now imports just that group, confirms it on the button, and keeps you on the results so your ticks in the other groups are preserved — only "Import All" takes you to Translations at the end.

= 1.1.2 =
* Changed: exporting your strings as a CSV inside a ZIP now splits a large site into separate CSV files of about 500 rows each, so every file stays small enough to open in a spreadsheet and send back in again without hitting your server's upload limits. Smaller sites still export as a single file.
* Fixed: importing a large translation file no longer times out or stops part-way. The import now gives itself room to finish and looks up existing translations in one pass instead of querying the database for every row, so even a big file imports cleanly.

= 1.1.1 =
* Fixed: the Scanner results no longer freeze the browser on a large site. On a site with tens of thousands of found strings the results list tried to draw every row at once and the page hung; it now draws the rows a page at a time, with a "Show more" button, so the results open instantly however many were found. Select All, the counts, and Approve/Import still act on every string, shown or not.
* Fixed: importing a large set of scanned strings to Translations now completes in full. Big imports were being silently cut short by a server input limit, so only the first couple of hundred strings were saved; the import is now sent in small batches and shows its progress, so every selected string is imported no matter how many there are.

= 1.1.0 =
* New: the Floating Blob switcher now has a pop-out direction choice on the Alignment tab — let the language menu open upwards, downwards, or automatically based on which corner the blob sits in.
* Changed: the design preview reflects the pop-out direction as you change it.

= 1.0.3 =
* Fixed: the upgrade button now opens the current RobArt Metaphrii checkout.

= 1.0.2 =
* Changed: translate your site into as many languages as you like, and edit every language on each row of the translation editor.
* Changed: the theme scanner now reads PHP files with PHP's own tokenizer, so the plugin no longer bundles any third-party libraries.
* Security: imported translations are filtered the same way as text typed in the editor, and every translation is checked again before it appears on your site.
* Security: switcher markup supplied by add-ons is filtered before it is shown.
* Fixed: the Dashboard widget no longer causes a database error before setup is finished.
* Fixed: the FAQ now says what the plugin does: widget text and menus are translated.
* Changed: the scanner reads every post, page and media item in batches, however many there are.
* Fixed: the Design page's switcher styles did not respond to clicks.
* Fixed: the login page no longer follows the language chosen on the front end.
* Fixed: ZIP imports now accept JSON files, and import temp files are cleaned up.
* Fixed: the readme and user manual now describe only what the free plugin does.

= 1.0.0 =
* New: translations now appear on your site for widget text, image alt text and Gutenberg blocks, as well as page and post content, menus and theme text. Pro also covers Elementor and ACF fields.
* New: SEO for each language: hreflang links with an x-default, canonical links that keep the chosen language (including with Yoast SEO and Rank Math), and a sitemap for each language in the WordPress sitemap.
* New: the Scanner tells you when a scan stopped at its limit, so you know not everything was scanned.
* New: Divi is now detected for page-builder scanning.
* Changed: the free plugin includes unlimited languages, the Dropdown switcher, and scanning of theme files, content, menus, widgets and alt text. Pro adds more switcher styles, JavaScript, plugin, ACF and page-builder scanning, and AI translation.
* Changed: the plugin no longer contacts any outside server. Licence activation now lives in the separate Pro version.
* Changed: the Scanner's code library now loads only while a scan runs, so it no longer clashes with other plugins that bundle a different version of it (Plugin Check, for example).
* Changed: the Scanner's switches follow the content types you tick, the duplicate checker follows Content Types, and Gutenberg options are greyed out when the block editor is turned off.
* Changed: Source Language in Settings is now shown read-only; set it in the setup wizard.
* Changed: Browser Language Detection and subdirectory language URLs are marked "coming soon". They were shown before but did not work yet.
* Fixed: saving Settings no longer wipes your Design settings.
* Fixed: the Inject switcher style now loads its dropdown styling and script.
* Fixed: the language dropdown in navigation menus now opens properly, including inside mobile menus.
* Fixed: language links on sites using plain permalinks no longer jump to the home page.
* Fixed (Pro): saving Settings no longer clears stored AI provider keys, and Pro design settings now save.
* Fixed (Pro): the Deactivate Licence button now works, and activating a key from the upgrade window no longer fails.
* Changed: database queries hardened: table names are restricted to safe characters and escaped, and lists of values are passed as prepared placeholders.
* Removed: the unused "Scan Frontend" setting and the empty Post Content box in the Scanner.

= 0.3.9 =
* Fixed (Pro): Pro features no longer switch off on pages loaded over plain http. The licence check now uses your saved site address, which is the same for http and https.

= 0.3.8 =
* Added: themes and plugins can hand editable text (such as Customizer values and menu names) to the scanner, so it can be translated like other theme text.
* Fixed: a language chosen from a link or a theme's own switcher now stays selected on the following pages.
* Fixed: translated page content now keeps its paragraphs and formatting.
* Fixed: line breaks pasted into the translation editor no longer break the layout of translated pages.
* Fixed: the Manage Translations tab counts now update as you save, approve, flag or delete strings, without reloading the page.

Older versions (0.3.7 and earlier) are listed in changelog.txt in the plugin folder.

== Upgrade Notice ==

= 1.3.0 =
A front-end-only scan now leaves out admin text properly, so your string list is far leaner. A new paint scan loads your pages and sorts collected strings into those that appear on a real page and those that don't — nothing is removed without your say-so.

= 1.2.1 =
Categories, tags and product attributes can now be translated, and Pro's Beaver Builder translations now show on your site.

= 1.2.0 =
Elementor pages now translate every text widget, and rich text pages keep their paragraphs, headings and lists in place instead of collapsing into one block.

= 1.1.0 =
The Floating Blob switcher can now open its language menu upwards, downwards, or automatically — set it on the Alignment tab.

= 1.0.3 =
The upgrade button now opens the current RobArt Metaphrii checkout.

= 1.0.2 =
Every language is editable in the translation editor, the scanner no longer needs bundled libraries, and imported translations are handled more safely.

= 1.0.0 =
First public release. Translations now appear for widgets, alt text and blocks, with hreflang links and a sitemap for each language. The plugin no longer contacts any outside server.

== Screenshots ==

1. Dashboard — translation progress, string types, and system overview.
2. Scanner — select post types and run a full string scan across your site.
3. Translations — source text with per-language textareas and approval status indicators.
4. Languages — add, reorder, and manage source and target languages.
5. Design — language switcher type grid with live preview wireframe.
6. Converter — import and export translations in CSV, PO, JSON, and ZIP formats.
7. Settings — scanner, switcher placement and system information.

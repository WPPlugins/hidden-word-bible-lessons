=== Hidden Word Bible Lessons ===
Contributors: brelandr
Tags: bible, scripture, discipleship, memorization, verse of the day
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.5.5
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Bible discipleship with 500 NIV lessons, memorization, Bible study tools, local public-domain Bibles, digests, and BYOK AI — all free.

== Description ==

Hidden Word Bible Lessons helps your church or ministry teach Scripture through structured, engaging weekly lessons. Each lesson breaks down a single verse into five rich sections:

* **The Blueprint** — The core scripture with memorization practice
* **The Context** — Historical and cultural background
* **The Narrative** — Events leading up to the verse
* **The Echo** — Cross-references connecting to the rest of Scripture
* **Discussion** — Reflection questions for small groups

= Features =

* 500-verse curated NIV curriculum (Biblica fair-use maximum)
* King James Version and World English Bible (public domain) included
* **Local Bibles** — download free public-domain translations (English, Spanish, French, German, Chinese, and more, including Catholic/Orthodox-scope texts) into your site database for offline reading and search
* Spaced-repetition memorization (SM-2), Flip cards and other practice modes, and review queue
* **Bible study** — verse notes with SOAP/HEAR/Inductive frameworks, Related verses (Treasury of Scripture Knowledge pack), tap-to-define Strong’s, book/chapter context chips, verse-scoped translation compare, Practice this verse, and optional church Shared study notes
* **Reading plans** — multi-day discipleship plans (anxiety, prayer, identity, gospel share, kids stories, Advent/Lent, and more) with progress tracking, day review navigation, shared reflections for leaders, and shortcodes/blocks
* Bible chapter reader with Hello AO audio (no key) and verse-synced read-along when timings are available; Spanish and Portuguese AO text editions; memorization “Listen to verse” speaks the exact verse text
* Bible Maps with biblical + modern place labels, passage/book toggle, and verse references
* Bible Concordance / Strong’s study tooling (Local Bibles offline; NIV/NLT via Biblia when configured)
* Optional BYOK: API.Bible, Biblia.com, YouVersion Platform, OpenAI / Claude (or WP AI Connectors)
* Licensed translation safety: NIV/ESV/NLT and similar wording is not embedded into AI prompts (display-only via API)
* Verse of the Day matches bible.com’s daily verse via YouVersion’s public list (no API key). Verse wording comes from the Bible stored on your site. Email digests, progress tracking, and PDF leader guides are included
* Custom scheduling, cohorts, study finder, and ask-a-question tools
* Gospel share pages (`/gospel/{id}`), QR/WhatsApp helpers, and optional gospel-response capture with consent
* Companion app support: church directory, app connect, Sign in with Apple, Sign in with Google, passkey account restore onto a new phone, and account deletion
* Gutenberg blocks and shortcodes; lesson catalog at `/bible-lesson/`

= Companion apps (iPhone and Android) =

Free native apps for iPhone and Android connect to your church site (or thehiddenword.org): Bible reading, memorization, reading plans, journal, and the same study tools above.

* **App Store:** https://apps.apple.com/app/the-hidden-word/id6793653651
* **Google Play:** https://play.google.com/store/apps/details?id=org.thehiddenword.companion
* Hub: https://thehiddenword.org

= Shortcodes =

* `[hwbl_lesson]` — Current scheduled lesson
* `[hwbl_lesson_list]` — Browse all lessons
* `[hwbl_verse_of_week]` — Compact scheduled verse
* `[hwbl_bible_reader]` — Read/listen to any chapter
* `[hwbl_bible_map]` — Map biblical places for a verse or chapter (OpenBible geocoding data)
* `[hwbl_bible_concordance]` — Word/phrase concordance (Local Bibles offline; NIV/NLT via Biblia when configured)
* `[hwbl_memorize_verse]` / `[hwbl_memorize_reviews]` — Memorize and review
* `[hwbl_plan_list]` / `[hwbl_plan]` — Browse or open a reading plan (optional `topic` filter)
* `[hwbl_verse_of_the_day]` / `[hwbl_study_finder]` / `[hwbl_ask_question]` — Daily verse and AI study tools
* `[hwbl_my_progress]` — Progress and streaks

= NIV Copyright =

Scripture quotations marked NIV are from THE HOLY BIBLE, NEW INTERNATIONAL VERSION®, NIV® Copyright © 1973, 1978, 1984, 2011 by Biblica, Inc.® Used by permission. All rights reserved worldwide.

The bundled NIV text is provided under Biblica's gratis use guidelines for non-commercial WordPress plugins (fewer than 500 verses, no complete books).

== External Services ==

Bundled NIV/KJV/WEB text is stored locally. All other external calls are optional and only happen when a site administrator explicitly enables a feature, supplies keys, or starts an import:

* Hello AO — free Bible text/audio API (no key); optional verse timing metadata for read-along highlight
* Bundled cross-reference pack derived from CrossReferences.org / Treasury of Scripture Knowledge (CC BY 4.0); served locally — no phone-home for Related verses
* API.Bible, Biblia.com, YouVersion Platform — optional translation providers (BYOK)
* bible.com — Verse of the Day page when the server can read it
* nodejs.bible.com — public Verse of the Day list (reference and image) used when bible.com blocks automated requests. No API key. Church sites do not need a YouVersion App Key for the daily verse
* OpenAI or Anthropic — optional AI explain/study/ask (BYOK or Connectors)
* BibleSuperSearch.com, eBible.org, BereanBible.com, theWord module archives (theword-modules.com), and the scrollmapper/bible_databases GitHub repository — used only when an administrator uses the built-in Local Bible Importer (Bible Lessons → Local Bibles) to download an additional public-domain translation
* GitHub (raw.githubusercontent.com, api.github.com) — used only when an administrator browses or installs a shared "Explain Pack" from the optional community catalog, or publishes/updates their own pack
* OpenStreetMap tile servers — used when Bible Maps is enabled with the Leaflet provider (browser loads map tiles; OSM attribution shown on the map)
* Mapbox — used only when an administrator selects Mapbox as the Bible Maps provider and supplies a Mapbox access token. Style presets include Outdoors (default), Light, Satellite, Streets, or a custom Mapbox Studio style URL (e.g. parchment/vintage themes)

Bundled OpenBible.info Bible-Geocoding-Data place index is licensed CC BY 4.0; attribution is shown with every map.

No license phone-home. No paid feature gates.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/hidden-word-bible-lessons/`
2. Activate through the 'Plugins' menu
3. Go to **Hidden Word Bible Lessons** in the admin menu — 500 lessons seed in the background. A **Today's Lesson** demo page is created on first activation.
4. Add `[hwbl_lesson]` to any page or use the **Bible Lesson** Gutenberg block
5. Configure schedule and translation under **Settings**; API keys and digests under **Advanced**
6. Optional: download public-domain Bibles under **Bible Lessons → Local Bibles**
7. If you previously used the separate Premium add-on, deactivate and delete that plugin

== Frequently Asked Questions ==

= How many NIV verses are bundled? =

500 single-verse lessons, using the full Biblica 500-verse gratis use allowance.

= Do I need a separate Premium plugin? =

No. Former Premium features are included in this plugin for free. Deactivate any older separate Premium install.

= Can I store more Bible translations on my site? =

Yes. Use **Bible Lessons → Local Bibles** to download public-domain translations into your database. Licensed editions (NIV, ESV, NLT, etc.) still use your API keys under Advanced.

= Can I add my own lessons? =

Yes. Create new Bible Lessons or edit the seeded 500-lesson curriculum.

= Does this work with page builders? =

Yes. Use the shortcode `[hwbl_lesson]` in any page builder text widget or the Gutenberg block.

= Where are the iPhone and Android apps? =

Download **The Hidden Word** from the App Store or Google Play (links in the description). Point the app at your church site running this plugin, or use the free hub at https://thehiddenword.org .

= Privacy Policy =

The hub operator’s policy for The Hidden Word (accounts, AI Ask, gospel-response contact details, testimonies, and prayer requests) is published at https://thehiddenword.org/privacy-policy . Church sites that run this plugin process most member data under that church’s own practices; review their privacy information as well.

== Screenshots ==

1. Tabbed lesson view with scripture, context, narrative, echo, and discussion tabs
2. Fill-in-the-blanks memorization widget
3. Verse of the Week scheduling on the front end
4. Lesson editor with verse reference and enrichment meta boxes
5. Plugin settings — schedule mode and translation switcher

== Security acknowledgments ==

Thank you, kta1kri, for these reports:

* Sign in with Google and Apple (2.4.0, 2.5.0): verified email required; accounts match only by provider subject.
* Prayer walls (2.5.1): a cohort wall is limited to that cohort.
* Prayer Requests in wp-admin (2.5.2): list limited to editors; prayer text is not stored in the title.
* App connect (2.5.3): a return link cannot carry its own site address.
* Leader journal inbox (2.5.5): Contributors and Authors cannot read shared reflections. Editors and assigned leaders can; a leader sees only their cohort members.

== Changelog ==

= 2.5.5 =
* Security: Thank you to kta1kri. The leader journal inbox is closed to Contributors and Authors. Please update.

Older releases are listed in changelog.txt.

== Upgrade Notice ==

= 2.5.5 =
Security update. Thank you to kta1kri for the reports listed above. Please update.

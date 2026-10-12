=== Rank Bix SEO – Lightweight SEO Toolkit with Multi-AI ===
Contributors: sumitsingh
Tags: seo, xml sitemap, schema, redirection, meta tags
Requires at least: 6.0
Tested up to: 7.1.3
Requires PHP: 7.4
Stable tag: 1.2.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Domain Path: /languages

Lightweight WordPress SEO plugin - meta tags, AI posts and meta, XML sitemaps, schema, redirections, 404 monitoring, and more.

== Description ==

**Rank Bix SEO** is the lightweight SEO plugin that gives you everything you need and nothing you don't. No bloat, no feature paywalls, no forced upgrades. Professional SEO tools that just work.

[rankbix.com](https://rankbix.com/) | [Features](https://rankbix.com/features/) | [Pricing](https://rankbix.com/pricing/) | [Docs](https://rankbix.com/docs/) | [Support](https://rankbix.com/support/)

https://www.youtube.com/watch?v=Rubuh5cTKt8

= The SEO Plugin That Respects Your Site =

Most SEO plugins are either too bloated, too complex, or lock essential features behind expensive plans. Rank Bix SEO is different. Every core feature is free, the codebase is lean, and you stay in control.

= Multi-AI Meta Generator =

Generate SEO titles and meta descriptions using your own API keys - no middleman markup. Choose from **OpenAI (GPT-4o)**, **Claude (Anthropic)**, **Google Gemini**, **Groq**, **Cohere**, or any **OpenAI-compatible** service (OpenRouter, DeepSeek, Ollama and more). Generate one post at a time or run bulk generation across hundreds of posts in minutes.

= AI Content - Write SEO-Ready Blog Posts =

A new module that writes complete draft posts with your own AI key, one at a time or on a schedule. Turn it on in **Features**, then open **Rank Bix > AI Content**. It uses the same API keys as the AI Meta Generator, so nothing is entered twice.

* **Generate** - Enter a focus keyword (optionally a title, or click Suggest titles). Rank Bix plans the outline, SEO title, meta description, slug, tags, category and FAQs, writes each section, creates featured and inline images, and saves a draft with native blocks, Rank Bix SEO fields, FAQ schema and an SEO score
* **Queue** - Add up to 50 keywords and get one draft every 15 minutes up to once a week, written in the background with WordPress cron
* **History & logs** - Every post has a step-by-step log with timings and the model used. Filter by status and retry stopped posts from where they stopped
* **Content defaults** - Brand, audience, tone, language, words to avoid, article length, sections, FAQs, category, images and one checked trusted source link
* **Connection test** - Check each AI provider with one click
* **No timeouts** - Each part of a post is its own small request, so long posts work on any hosting
* **Safe by default** - Posts are saved as drafts, a daily limit protects your API bill, and if one provider is rate limited or out of quota another connected provider takes over

= Live SEO Score and Keyword Analysis =

A live SEO score ring shows a 0-100 score as you write. See keyword density, whether your focus keyword appears in the title and description, content word count, reading time, and internal/external link counts - all updated in real time without running a separate analysis tool.

= SERP Preview =

See exactly how your page will look in Google search results before you publish. Switch between **Desktop** and **Mobile** previews. Featured image thumbnail shown alongside the snippet - just like Google displays it.

= Everything Else You Need =

**Sitemaps**

* XML Sitemap with sitemap index and per post-type sub-sitemaps
* Google News Sitemap
* HTML Sitemap shortcode
* Auto-ping search engines on publish via IndexNow

**Schema / Structured Data**

* Article, Product, Review, HowTo, FAQ, BreadcrumbList, LocalBusiness
* JSON-LD output - no microdata, no render-blocking scripts

**Social and Open Graph**

* Open Graph tags for Facebook and LinkedIn
* Twitter / X Cards
* Custom OG image per post

**Redirections and Monitoring**

* Redirections Manager (301, 302, 307, 308) with auto-redirect on slug change
* 404 Monitor with CSV export
* Broken Link Checker

**Content and Images**

* Bulk SEO Editor - update titles and descriptions across all posts
* Image SEO - auto alt text and title on upload
* Image Alt Audit with bulk auto-fill
* Duplicate Page

**Technical SEO**

* Canonical URLs
* Robots.txt editor and URL tester
* LLMs.txt for AI crawlers
* Breadcrumbs shortcode and template function
* Header & Footer code injector - inject scripts, styles, and tracking codes into the head, body, or footer of every page
* Cookie Bar - GDPR-compliant cookie consent with Google Consent Mode v2 and Matomo integration
* Import from Yoast SEO, Rank Math, All in One SEO, and SEOPress

= Why Developers Trust Rank Bix SEO =

* Passes the official WordPress Plugin Check (PCP) with no errors or warnings
* Module-based - enable only what you need
* Zero frontend scripts unless a feature requires them
* Developer-friendly shortcodes and template functions
* Works with posts, pages, WooCommerce products, and all public custom post types

= Need More? Upgrade to Pro =

[Rank Bix SEO Pro](https://rankbix.com/pricing/) adds powerful features for agencies and power users:

* **GSC Performance** - Real Google Search Console data inside WordPress
* **Site Audit** - Automated technical SEO crawl of your entire site
* **Rank Tracker** - Monitor keyword positions over time
* **Schema Templates and Rules** - Reusable JSON-LD templates with auto-assignment by post type
* **Client Reports** - Branded SEO reports for agency clients
* **White Label** - Rebrand the plugin for client sites
* **Role Manager** - Control SEO access by user role
* **WooCommerce SEO** - Enhanced product schema, OG tags, and breadcrumbs
* **Multi-location** - Schema-rich location pages for multi-location businesses
* **AI Alt Text Generator** - Bulk AI-generated image alt text
* **AI Content Pro** - Internal links, review and scheduled publishing, topic ideas, refresh old posts, and an editable writing prompt (uses your own AI API key)
* **Advanced Redirections, .htaccess Editor, Video Sitemap, and more**

= Translations =

Rank Bix SEO is translation-ready and currently available in the following languages:

* **English (US)** - default
* **Hindi (hi_IN)** - हिन्दी
* **Korean (ko_KR)** - 한국어
* **Portuguese (Brazil) (pt_BR)** - Português (Brasil)

All translations are community-contributed at [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/rankbix-seo/). Thank you to every contributor who has helped make this plugin accessible worldwide.

== Installation ==

1. Upload the `rankbix-seo` folder to `/wp-content/plugins/`.
2. Activate the plugin through **Plugins → Installed Plugins**.
3. Go to **Rank Bix SEO** in the WordPress admin menu.
4. Configure your settings under **Rank Bix SEO → Settings**.
5. Edit any post or page to add SEO title, meta description, focus keyword, schema, social image, and other SEO settings.

== Frequently Asked Questions ==

= Does Rank Bix SEO work with WooCommerce? =

Yes. Rank Bix SEO supports WooCommerce products in the post editor meta box, bulk SEO editor, sitemap, and schema features.

= Does Rank Bix SEO support custom post types? =

Yes. Rank Bix SEO supports public custom post types with UI. They can be used in the SEO meta box, sitemap, and bulk editor.

= Can I import SEO data from Yoast SEO, Rank Math, or All in One SEO? =

Yes. Go to **Rank Bix SEO → Content Manager → Import SEO** tab and choose your source plugin. Rank Bix SEO can import SEO titles, meta descriptions, focus keywords, canonical URLs, and noindex settings.

= Will Rank Bix SEO slow down my website? =

No. Rank Bix SEO is designed for performance. The XML sitemap is cached, AI model lists are loaded only when needed, and redirects use a dedicated database table with a fast lookup process.

= Do I need an API key for AI features? =

Yes. You need at least one API key from a supported AI provider. AI features do nothing if no key is configured.

= Is any data sent to AI providers automatically? =

No. Data is only sent when you configure an AI provider API key and click an AI generation button, or when posts you added to the AI Content queue are written at the times you chose.

= What data is sent to AI providers? =

When you click an AI generation button, Rank Bix SEO sends the post title and optionally a plain-text excerpt of the post content to the selected provider. You can stop sending post content with **Settings → Tools → Allow sending post content to AI providers**. When it is off, only the post title is sent. AI Content sends your focus keyword, title, brand details and Content defaults, and never sends existing post content.

= Can I stop the plugin from pinging search engines? =

Yes. Go to **Rank Bix SEO → Settings → Sitemap** and uncheck **Auto-pings Google & Bing on publish**.

= How do I add breadcrumbs to my theme? =

Add this function to your theme template:

`<?php rankbix_seo_breadcrumbs(); ?>`

Alternatively, use the shortcode:

`[rankbix_seo_breadcrumbs]`

= How do I display an HTML sitemap? =

Use this shortcode on any page:

`[rankbix_seo_sitemap]`

Optional shortcode attributes include `show_tags="0"`, `columns="3"`, and `orderby="date"`.

= Where is the redirect debug tool? =

Visit any redirected URL and append `?rankbix_seo_debug_redirect=1`. Logged-in administrators can see redirect match details instead of being redirected.

= Can I use Rank Bix SEO only for basic SEO? =

Yes. You can use only the features you need, such as meta titles, descriptions, Open Graph, sitemap, schema, redirects, or breadcrumbs.

= Does the AI meta generator cost extra? =

No. You use your own API key from OpenAI, Claude, Gemini, Groq, or Cohere and pay only your provider's standard rate. Rank Bix SEO adds no markup and requires no Rank Bix account to use AI features.

= Can I use multiple AI providers, or do I have to pick one? =

You can add API keys for all five supported providers and switch between them at any time. This lets you compare output quality or use a cheaper model for bulk generation and a more capable model for individual posts.

= Does Rank Bix SEO require a Rank Bix account? =

No. Every free feature works without creating an account. A licence key is required to activate Rank Bix SEO Pro, but there is no account login step inside WordPress.

= What happens to my SEO data if I deactivate the plugin? =

Your SEO data - titles, descriptions, OG images, redirect rules, schema settings - is stored as standard WordPress post meta and options. It stays in your database after deactivation. You can choose to delete it permanently on uninstall via **Rank Bix SEO → Settings → Advanced → Remove data on uninstall**.

= Does Rank Bix SEO work with Elementor, Bricks, Kadence, and other page builders? =

Yes. The SEO meta box appears on any post or page regardless of which builder you use to edit the content. Page builder output is analysed in the same way as the standard block editor.

= What is IndexNow and should I enable it? =

IndexNow lets you notify Bing and other participating search engines the moment a page is published or updated, rather than waiting for them to crawl it on their schedule. It is optional but recommended. Enable it in **Rank Bix SEO → SEO Tools → IndexNow**.

= What is LLMs.txt and do I need it? =

LLMs.txt is an emerging standard that tells AI crawlers - such as those used by ChatGPT, Perplexity, and Claude - what your site is about and which pages they may reference. If you want your content to appear in AI-generated answers, enabling LLMs.txt in **Technical SEO** is a simple step that takes under a minute.

= Does Rank Bix SEO work on WordPress Multisite? =

Basic multisite compatibility is included. Each subsite manages its own SEO settings, sitemap, and redirects independently. Network-level management across all subsites is on the Pro roadmap.

= What is AI Content and how do I turn it on? =

AI Content writes complete draft blog posts with your own AI key. Go to **Rank Bix > Features**, turn on **AI Content**, then open **Rank Bix > AI Content**. Enter a focus keyword and click **Generate**, or add several keywords to the queue. It is off by default, so nothing changes on your site until you turn it on.

= Do I need a separate API key for AI Content? =

No. AI Content uses the same keys as the AI Meta Generator, saved in **Settings > Tools > AI Meta Generator - API Keys** (or as constants in `wp-config.php`). Use the **Connection test** tab to check each key in one click. Writing works with OpenAI, Claude, Gemini, Groq, Cohere or any OpenAI-compatible service. Images need an OpenAI or Gemini key that has image access.

= How much does AI Content cost? =

Rank Bix adds no charge or markup. You pay your AI provider directly at their normal rate. Before you start, the **This post will** panel and the queue show roughly how many AI requests a post or queue will make, including paid image requests. A **Maximum AI posts per day** setting (default 20) protects your bill.

= What happens if I have no AI API key? =

Nothing breaks and no data is sent anywhere. The AI Content tabs that need a key (Generate, Connection test) show a "No AI provider is set up yet" card with an **Add an API key** button that opens Settings > Tools. History & logs and Content defaults still work, so you can set everything up first. If a key is removed while posts are queued, those posts stop with a clear message in their log instead of retrying, and **Retry** continues them once a key is added. The rest of Rank Bix SEO works as normal without any AI key.

= Can I use a free AI API key? =

Yes, but free keys have limits, so expect fewer posts and often no images:

* **Text** - Free tiers (for example Gemini, Groq, Cohere trial keys or free OpenRouter models) allow only a small number of requests per minute and per day. One post takes about 8 to 12 requests, so a free key may manage only a few posts a day, and long posts or a busy queue can hit the limit part way through.
* **Images** - Most free keys cannot create images at all (a free Gemini key usually has an image quota of 0). Images need an OpenAI or Gemini key with billing turned on.
* **Paid-only providers** - OpenAI and Claude API keys need credit on your account, even when you also use their free chat apps.

AI Content is built to cope with this. It waits as long as the provider asks before retrying, switches to another connected provider when one is limited, skips images without losing the post, and keeps text and image limits separate so an image problem never stops the writing. For the best results with a free key, turn images off under **Content defaults > Images**, set the queue to one post every hour or more, and keep **Maximum AI posts per day** low. Limits are set by each provider and change over time, so check your provider's own page for current numbers.

= Will AI Content publish posts without my review? =

No. In the free version every post is saved as a draft for you to check and publish yourself.

= Will long posts time out on shared hosting? =

No. Each part of a post (plan, intro, each section, conclusion, images, save) runs as its own short request, so even long posts stay well inside normal server time limits.

= How does the queue work? Do I need a server cron? =

Add up to 50 keywords, a start time and an interval, and Rank Bix writes one post per interval in the background with WordPress cron. WordPress cron runs when someone visits your site, so on low-traffic sites posts can run late. For on-time posts, set up a real server cron. If posts are overdue, History & logs shows a warning and a **Run the queue now** button.

= Will queued posts run if nobody visits my site? =

Not on time. The queue uses WordPress cron, which only runs when someone loads a page on your site: a visitor, a search engine bot, or you opening the admin. Nothing is lost if your site is quiet. Overdue posts wait in the queue and are written, in order, on the next visit, still within your daily limit. History & logs warns you when queued posts are overdue and has a **Run the queue now** button.

To run the queue on time without visitors, set up a real server cron job that calls WordPress every few minutes, for example:

`*/5 * * * * curl -s https://example.com/wp-cron.php?doing_wp_cron > /dev/null`

Many hosts let you add this in their control panel. On managed hosts such as WP Engine, where you cannot add cron jobs yourself, ask your host's support to run WordPress cron from the server.

= Why did a post stop, or why is there no image? =

Open **History & logs** and click **Log** on that post to see each step and the exact error. The most common causes are an invalid API key, a rate limit or an empty quota. Many free AI keys (for example a free Gemini key) have no image quota, so the image step is skipped and the post is still saved without images. When another connected provider is available, AI Content switches to it automatically. Click **Retry** to continue a stopped post from the step where it stopped.

= Can AI Content write in my language? =

Yes. Set the language under **Content defaults > Brand**. It defaults to your site language, and posts are written, counted and scored correctly in any script, including Hindi, Arabic and Russian.

= Is AI-written content bad for SEO? =

Search engines judge content by how helpful it is, not by how it was written. AI Content gives you a well-structured draft with SEO fields, FAQ schema and a checked source link. Always review the draft and add your own experience, examples and facts before publishing. Publishing large numbers of unreviewed AI posts can be treated as spam.

= Does Rank Bix SEO work with multilingual sites? =

Yes. Rank Bix SEO is compatible with WPML and Polylang. Each language version of a post or page has its own SEO title, meta description, focus keyword, and OG image. The XML sitemap includes all language variants automatically. The plugin interface itself is translation-ready and available in English, Hindi, Korean, and Brazilian Portuguese, with more languages added via [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/rankbix-seo/).

== Screenshots ==

1. Rank Bix SEO dashboard with module status, quick actions, published content counts, and site information.
2. General SEO settings for homepage metadata, title separator, content analysis, breadcrumbs, and title templates.
3. Social settings for Open Graph and Twitter Cards with default social image and Twitter card type.
4. Sitemap status screen with active XML sitemap URL, Google Search Console action, and included sitemap content.
5. Advanced settings for webmaster verification tags, robots.txt rules, AI provider API keys, and preferred AI models.
6. Local Business schema settings for business name, type, phone, address, city, and country code.
7. Redirections manager with 301, 302, and 307 redirect support, notes, CSV import/export, and redirect hit tracking.
8. XML sitemap settings with sitemap format options, News sitemap link, and auto-ping settings for Google and Bing.
9. Bulk SEO Editor for editing SEO titles, meta descriptions, focus keywords, noindex status, and SEO scores across posts.
10. Duplicate Page settings for user roles, post types, clone link location, redirect behavior, status, and copy options.
11. Post editor SEO meta box with SEO title, meta description, canonical URL, focus keyword, schema, AI meta tools, social preview, and readability tabs.
12. Post listing with SEO Score column showing a colour-coded score badge for each post - green for good (70+), orange for OK (40–69), red for poor, and grey when no focus keyword is set.
13. WordPress Plugin Check (PCP) results showing Rank Bix SEO passing all checks across General, Plugin Repo, Security, Performance, and Accessibility categories with no errors or warnings found.

== Changelog ==

= 1.2.4 =

**New Features**

* **New module: AI Content** - Write complete, SEO-ready draft posts with your own AI key, one at a time or on a schedule. Find it under Rank Bix > AI Content after turning it on in Features (it is off by default). It has four tabs: Generate, History & logs, Content defaults and Connection test. It uses the API keys you already set in Settings > Tools, so nothing is entered twice and existing keys keep working. The Connection test tab lists each provider with a key, the model it will use and a Test connection button. If a provider has retired the default model, Rank Bix switches to a working model from your account and tells you which one. The Content defaults tab sets which AI writes, which creates images and the image model, your brand (name, what you do, audience, tone, language, words to avoid, pre-filled from your site and Local Business details), article length, number of H2 sections, FAQ count (saved as FAQ schema), default category, and featured and inline images with an image style. A Preview full prompt button shows exactly what will be sent to the AI.
* **AI post generation** - AI Content now writes complete draft posts. Enter a focus keyword (and optionally a title, or click Suggest titles) and Rank Bix plans the outline, SEO title, meta description, slug, tags, category and FAQs, writes each section, creates the featured and inline images, then saves a draft with native blocks, the Rank Bix SEO fields, FAQ schema and an SEO score. Each part runs as its own small request, so long posts never hit server timeouts, and live progress shows every step.
* **AI content queue** - Queue up to 50 keywords at a time and Rank Bix creates one draft per interval (every 15 minutes up to once a week) in the background with WordPress cron. Posts are always saved as drafts for review.
* **History & logs** - Every generated post has a step-by-step log with timings and the model used. Failed steps retry automatically, failed images are skipped without losing the post, and stopped jobs can be retried from where they stopped.
* **AI Content safeguards** - A new "Maximum AI posts per day" setting (default 20) protects your API bill; queued posts over the limit move to the next day. The queue shows how many drafts and paid image requests it will create before you add it. If WordPress cron is not running, History & logs warns about overdue posts and offers a Run the queue now button. Images from stopped jobs are cleaned up after 7 days, and finished job logs after 90 days.
* **AI provider fallback** - When the writing or image provider is rate limited, out of quota or overloaded, AI Content switches to another connected provider for that step and logs the switch. Rate limits and overloads now wait as long as the provider asks before retrying.
* **Getting Started checklist** - A new dashboard card for fresh installs. It detects existing Yoast, Rank Math, AIOSEO or SEOPress data and prompts an import, then checks the homepage SEO title, default social image, XML sitemap and Search Console submission. Steps tick off automatically as they are completed, with a progress bar and a dismiss option.
* **"Show me" setup guides** - Each Getting Started step has a "Show me" button that opens the right settings page, switches to the right tab and highlights the exact field to fill in, with a short tip on what to enter and where to save.
* **Quick tour** - A four-stop welcome tour opens once for each admin on their first dashboard visit, pointing out the checklist, Features and Settings. It can be replayed any time from the "Quick tour" button on the dashboard.

**Improvements**

* **Automatic SEO titles and descriptions per post type** - Each post type now has a meta description template next to its title template (Settings > General > Title & Description Templates). Posts with an empty SEO Title or Meta Description use them automatically, and like Yoast and Rank Math nothing is saved, so renaming a post or changing a template updates every post that has no custom value. The default description is now a clean summary of up to 155 characters that ends on a full sentence or word (it used to be 30 words, often over Google's limit). The post editor shows the automatic title and description in grey in the fields and in the search and social previews, updating live as you edit the post title, and the SEO score now checks them too.
* **Near-zero queries on visitor pages** - Rank Bix now remembers which of its settings a site has never saved and tells WordPress up front, so reading them costs no database query (a setting drops off that list the moment it is saved). Normal redirect lookups, the default social image and the location schema are also cached. On our test sites a Rank Bix homepage now runs 1 to 4 database queries, search pages none, and a 404 page only the 404 log entry.
* **Lighter 404 logging** - Logging a missing URL no longer rewrites cache entries on every hit, which mattered most when bots request many missing URLs.
* **No wasted cache rebuilds** - Opening "Add New", saving drafts and autosaves no longer clear the sitemap, SEO score and Bulk Editor caches. Only changes to published content clear the sitemap.
* **Faster front end** - Rank Bix now runs far fewer database queries on every page view (on our test site the homepage went from 51 to 9 Rank Bix queries, single posts from 17 to 6, sitemaps from 4 to 1). Image SEO no longer searches the media library for images that already have alt and title text, sites with no redirects run no redirect query, the redirect lookup and its trailing-slash fallback are one query, and settings read on every page are now loaded with WordPress's other settings instead of one query each. Page output is unchanged.
* **Lighter admin** - The redirects table check no longer runs on every admin page, and the slug-change notice only looks for its data on post screens.
* **Sitemap self-repair** - If another plugin or a settings change clears WordPress's rewrite rules while Rank Bix is not loaded, sitemap_index.xml stopped working until the next update. Rank Bix now notices this on the next admin visit and restores the rules.
* **OpenAI-compatible AI provider** - A new option in Settings > Tools > AI Meta Generator - API Keys connects any service with an OpenAI-compatible API, including OpenRouter, DeepSeek, Mistral, Together, Fireworks, xAI, Perplexity and local Ollama. Enter a base URL, an optional key and a model name.
* **API keys in wp-config.php** - AI keys can now be defined as constants (for example `RANKBIX_SEO_OPENAI_KEY`), which take priority over keys saved in the database.
* **Faster, more reliable AI calls** - All AI features now share one connection layer. A wrong API key fails straight away instead of retrying several models, model lists are cached for six hours instead of fetched on every editor visit, and retired default Groq models were replaced.
* **AI posts built to score 80+** - The SEO title is fitted to the right length with the focus keyword near the start, the URL slug is built from the keyword, and a new "Cite one trusted external source" option adds one outbound link that is checked to exist before it is added.
* **Modern AI Content screens** - Generate now has one composer with option chips and a live "This post will" summary. The progress timeline shows how long each step took. The queue card previews the publish dates and the number of AI requests before you add it. Content defaults has a side menu and an unsaved-changes bar.
* **History & logs filters and pages** - Filter jobs by All, Queued, In progress, Done, Stopped or Cancelled, each with a count, 20 per page. Row buttons (Edit draft or Edit post, Log, Retry, Delete) share one design, and an open log is highlighted together with its row.
* **Separate text and image limits** - When an image provider runs out of quota (for example a free Gemini key with no image quota), only images pause and the text keeps being written. The log says exactly what to fix.


**Bug Fixes**

* Fixed SEO scores, keyword density, content length and reading time being wrong for non-English content (for example Hindi, Arabic or Russian). Words are now counted correctly in every script.
* Fixed the "Focus keyword in URL slug" check failing for keywords and slugs written in non-Latin scripts.
* Fixed the AI meta generator sending post content even when "Allow sending post content to AI providers" was turned off.
* Fixed the "SEO: Sitemap Off" toolbar alert and the dashboard widget alert linking to the Sitemap settings tab, which cannot turn the sitemap back on. They now open Features with the XML Sitemap toggle highlighted.
* Fixed PHP warnings ("Undefined array key 5") written to the error log on every visit to the Features page.
* Fixed the redirect count on the dashboard not updating after a CSV import or an automatic slug-change redirect.
* Fixed "Delete all data on uninstall" leaving many Rank Bix settings behind (per post type and taxonomy noindex, breadcrumb and TOC styles, licence details and scan results). Every Rank Bix option and cached value is now removed when this option is ticked. Nothing changes when it is not ticked.
* Fixed noindex and password-protected posts appearing in the multilingual (hreflang) sitemap.
* Fixed Product schema with a single star rating being output as an aggregate rating from 1 review, which Google can flag as invalid. It is now a Review with the post author, as Google requires.
= 1.2.3 =

**Compatibility**

* Tested and confirmed compatible with WordPress 7.1.

**New Features**

* **Header & Footer code injector** - A new Technical module that lets you inject custom scripts, styles, and tracking codes (Google Analytics, Tag Manager, cookie banners, Meta Pixel, etc.) into the `<head>`, immediately after `<body>` open, or before `</body>` close on every page. Three independent CodeMirror HTML editors with real-time syntax highlighting. The Save button disables automatically when syntax errors are detected. PHP tags are stripped server-side so only HTML runs. The module is zero-impact when toggled off - no frontend output, no admin menu entry.
* **Conditional injection** - Each of the three Header & Footer code areas (head, body, footer) now has an "Apply to" dropdown so you can target injection to All pages, Homepage only, All singular pages, Blog posts only, or Pages only. Mix and match per area - for example, inject Analytics globally but target a cookie banner to all singular pages only.
* **Per-post disable** - A new checkbox in the SEO meta box Advanced tab lets you disable all head/footer code injection on individual posts or pages. Useful for landing pages or pages with their own tracking setup.
* **Dashboard Module Status** - Header & Footer now appears in the Module Status card on the dashboard so you can see its on/off state at a glance alongside all other modules.
* **Admin toolbar** - Header & Footer is now listed in the Rank Bix SEO admin toolbar dropdown for quick one-click access from any page.
* **Hide toolbar score badge** - A new option in Settings > General > Admin Toolbar lets you hide the coloured SEO score pill from the toolbar. Useful on PHP-template sites where the score count may not reflect actual frontend output.
* **Toolbar score badge - smart threshold** - The SEO score badge in the admin toolbar is now hidden automatically when the stored post content has fewer than 50 words after stripping shortcodes and HTML tags. Prevents a misleading score from appearing on PHP-template or page-builder pages where the editor content is minimal but the rendered frontend output is not.
* **Keyword in URL slug - skip for homepage and posts page** - The "Focus keyword in URL slug" check is now skipped entirely when editing the static front page or the designated blog archive page. The slug for those pages does not represent their public URL (which is always `/`), so a failing slug check was misleading and is no longer shown.
* **SEOPress importer** - You can now import titles, descriptions, focus keywords, canonicals, noindex, and nofollow settings from SEOPress. Appears automatically on the Import tab whenever SEOPress data is detected in the database.
* **Cookie Bar** - A new Technical module for GDPR-compliant cookie consent. Displays a fully customisable banner (position, message, button text, background/text colours, cookie duration). Integrates with Google Consent Mode v2 and Matomo. Automatically blocks scripts injected via the Header & Footer module until the visitor accepts. Toggling the module off disables all frontend output and removes the admin menu entry.

= 1.2.2 =

**New Features**

* **Header & Footer code injector** - A new Technical module that lets you inject custom scripts, styles, and tracking codes (Google Analytics, Tag Manager, cookie banners, Meta Pixel, etc.) into the `<head>`, immediately after `<body>` open, or before `</body>` close on every page. Three independent CodeMirror HTML editors with real-time syntax highlighting. The Save button disables automatically when syntax errors are detected. PHP tags are stripped server-side so only HTML runs. The module is zero-impact when toggled off - no frontend output, no admin menu entry.

= 1.2.1 =

**New Features**

* **Redesigned SEO meta box** - The SEO tab has been completely rebuilt with a modern, data-rich layout that makes it faster to optimise every post without switching tools. The redesign is non-destructive - all saved SEO data is preserved and works without any migration.
* **Live SEO score ring** - An animated circular score ring sits at the top of the SEO tab showing a 0-100 score based on your keyword analysis results. The ring fills with a colour-coded stroke (green 70+, amber 40-69, red below 40) and updates live after every analysis run. A "Great / Good / Needs work" label appears beneath the number.
* **Keyword density chip** - As you type your focus keyword, a real-time KD badge appears showing the keyword density as a percentage of total post content. Green for the ideal 0.5-2.5% range, amber outside it.
* **Keyword-in-field indicators** - Green "Keyword found" or red "Keyword missing" badges appear next to the SEO Title and Meta Description labels and update live as you type in any of the three fields - no need to run a full analysis to see whether your keyword is present.
* **Visual length bars** - SEO Title and Meta Description each show a colour-coded progress bar beneath the input reflecting the current character count relative to the recommended range (green = good, amber = short, red = over).
* **Content stats strip** - Word count, estimated reading time (200 wpm), and internal/external link counts are calculated from the post content and displayed in the keyword header on every page load. Word count is a feature many competing plugins lock behind premium plans.
* **Search Preview open by default with device toggle** - The SERP preview now expands automatically when the meta box loads. A Desktop/Mobile toggle in the header lets you switch between a full desktop result and a mobile card view without leaving the tab.
* **Featured image in SERP preview** - The desktop and mobile SERP preview cards now show a thumbnail of the post's featured image (or OG image if set) on the right side of the result snippet, matching how Google displays image-rich results.
* **SEO Title column** - The posts list now shows the full SEO title (up to 60 characters) giving you a clear at-a-glance view of your optimised title without opening each post.
* **SEO Desc column** - The posts list now shows the meta description (up to 160 characters), letting you review your full description content at a glance across all posts.

**Bug Fixes**

* **Social preview cards showing "No image selected" despite featured image set** - On block editor (Gutenberg) pages, the social preview cards incorrectly showed the placeholder text on page load even when a featured image was set. The JS initialisation ran at 50ms before Gutenberg's media store cached the attachment, found no image, and overwrote the PHP-rendered card. Fixed by reading the image URL from the PHP-rendered preview element (which already has the correct URL resolved server-side) rather than racing the async media store.
* **OG image Remove button not clearing SERP thumbnail** - Clicking Remove on the OG image left a stale URL in the preview image element, which caused the old image to reappear when the social cards next updated. The Remove handler now clears the `src` attribute before calling the image update routine.

**Improvements**

* **SEO Title optimal range updated to 50-60 characters** - The recommended title length has been tightened from 40-70 to 50-60 characters, matching Google's desktop truncation point (~580-600 px). The progress bar, character counter, score check, bulk editor, and all JS now reflect the new range consistently.
* **Post and Page are always enabled for SEO Meta Box** - Post and Page post types are permanently enabled in Settings and cannot be disabled, removing a common source of misconfiguration. All other post types remain optional.
* **Default post types changed to Post and Page** - Fresh installs and fallback behaviour now default to Post and Page only, rather than all public post types on the site.
* **Focus Keyword column removed from posts list** - The Focus Keyword column has been removed from the posts/pages list table to reduce clutter. The keyword is still used internally for all score and analysis calculations.
* **TOC theming via CSS custom properties** - The Table of Contents block now uses CSS custom properties (`--toc-max-width`, `--toc-title-size`, `--toc-item-size`) for its layout and sizing, making site-level theme overrides simpler without needing to target deeply nested selectors.

= 1.2.0 =

**New: Complete UI Redesign with Sidebar Navigation**

* **New sidebar navigation** - All plugin screens now share a persistent left-hand sidebar, giving you one-click access to Dashboard, Settings, Image SEO, Redirections, 404 Monitor, Schema Templates, Rank Tracker, and all other modules from any page
* **Dashboard SEO Scores widget** - A new SEO Scores card on the dashboard shows a Good / OK / Poor breakdown of your published content, with a post-type switcher (Posts, Pages, and any custom post types) and direct View links that open the post list pre-filtered by score band
* **Settings tabs reorganised** - Image SEO moved from the Advanced tab to General (where always-on core features live); AI Meta Generator API keys and model preferences moved from Advanced to Tools; 404 Monitor removed from Settings entirely (free) - access it directly via the sidebar link
* **Image SEO template fix** - The %filename% variable now correctly resolves the original upload filename on newly uploaded images (previously fell back to the post title due to a WordPress hook timing issue where `_wp_attached_file` meta is written after `add_attachment` fires)

= 1.1.15 =
* Added: Sitemap post-type exclusions - choose which post types to include or exclude from your XML sitemap
* Added: Split archive noindex controls - separately control noindex for author archives, date archives, and media attachment pages
* Added: Organization / Person Knowledge Graph schema - output JSON-LD on your homepage to power Google Knowledge Panels
* Added: Global robots snippet controls - set max-snippet, max-image-preview, and max-video-preview directives site-wide
* Added: Facebook App ID and Twitter/X site handle settings for Open Graph and Twitter Cards
* Fixed: Duplicate redirect entries when the same source URL is saved more than once
* Fixed: Auto-created redirects causing double-prefix URLs on subdirectory installs
* Fixed: Bulk delete on Redirections page returning "No IDs provided" error
* Fixed: 404 Monitor prune lock now set before the COUNT query to prevent excessive database queries
* Fixed: Pagination offset computed before page clamp, causing empty results on out-of-range page numbers

= 1.1.14 =

**New Features**

* **Breadcrumbs module - complete rewrite** - The breadcrumb trail builder has been rebuilt from the ground up as a shared static method (`build_trail()`) used by both the visual renderer and JSON-LD schema output, ensuring they never drift out of sync. The trail now handles WooCommerce products (shop page + deepest product category ancestors), standard blog posts (blog archive page + category ancestors), hierarchical pages (all page ancestors), custom post types (archive link + first hierarchical taxonomy path), taxonomy archives (term ancestors for nested categories/tags), date archives (year, month, day with linked parent levels), search results, 404 pages, and author archives. All breadcrumb links include `aria-current="page"` on the final item for accessibility and Google compliance.
* **Breadcrumbs - dedicated Settings tab** - A new Breadcrumbs tab appears in Settings when the module is active. It is automatically hidden when the module is disabled and the settings page redirects to General. The tab provides Display Settings (separator field with quick-pick buttons for common characters, home label, prefix text, include archive page toggle) and a Usage card with the PHP function and shortcode reference.

**Improvements**

* **Settings - Robots & Indexing tab reordered** - The robots.txt editor and LLMs.txt cards now appear at the top of the tab, with the noindex settings card below. Files that are actively served take visual priority over indexing directives.
* **Features page - Configure links** - All modules on the Features page now show a Configure link pointing directly to their relevant settings section: Breadcrumbs to `#breadcrumbs`, IndexNow to `#tools`, LLMs.txt to `#robots`, Robots to `#robots`. Modules with no dedicated settings section show an Active badge only.
* **Tools tab - IndexNow key file link** - The "Key file served at: /hash.txt" label has been replaced with "Key file: View key file" to avoid repeating the key hash that is already shown above.
* **Bulk Editor - private posts excluded** - Private posts and non-navigable post types (Elementor templates, JetEngine templates, etc.) are now excluded from all Bulk Editor queries, the post count, the status dropdown, and the Average SEO Score calculation.
* **Breadcrumb CSS - CSS custom properties** - Frontend styles now use CSS custom properties (`--rbs-bc-link`, `--rbs-bc-current`, `--rbs-bc-sep-color`, `--rbs-bc-size`) with defaults, making Pro style overrides possible without modifying the stylesheet. Font size unified to 16px (14px on mobile). Elementor kit override compatibility added via `!important` on color and font-size declarations.
* **Meta title - archive pages** - Post type archives, date archives (year/month/day), and author archives now generate proper titles. Previously post type archive pages fell through to the `else` branch returning only the site name.
* **Meta title - template variable resolution** - `%post_title%` in a taxonomy title template now resolves to the term title instead of showing literally when called without a post object. All remaining unresolved `%variable%` placeholders are automatically stripped after replacement so they never appear in the browser tab.
* **Meta description - archive and search pages** - Meta descriptions are now generated for post type archives (using the post type description), author archives (using the author bio), and search result pages (a "Search results for: query" string). Previously these pages output no description at all.

**Bug Fixes**

* **Error with Yoast SEO** - `RankBixSEO_TOC::add_heading_ids()` and `maybe_auto_insert()` declared a strict `string` type on the `$content` parameter. Yoast SEO calls `get_the_excerpt()` internally which triggers the `the_content` filter with `null`, causing a fatal TypeError. Both methods now accept `?string` (nullable) and return early safely.
* **Title template `%post_title%` not replaced on archives** - When a taxonomy title template was saved containing `%post_title%`, it was passed through `resolve_template()` with a null post object, leaving the placeholder literal in the browser title.
* **Post type archives showing only site name** - `get_title()` had no `is_post_type_archive()` branch, so post type archive pages returned only `get_bloginfo('name')` instead of the archive title.
* **Dashboard widget - false homepage title alert on static front page** - The "Homepage SEO title is not set" alert in the dashboard widget checked only the global `rankbix_seo_home_title` option. When WordPress is configured to use a static page as the front page, the SEO title lives in the page's own post meta (`_rankbix_seo_title`), not the global option. The widget now checks post meta for static front pages, suppressing the alert when the title is set on the page itself. The alert link also now points directly to the page editor rather than General settings.

= 1.1.13 =

**New Features**

* **Elementor SEO panel** - A dedicated SEO tab now appears in the Elementor editor sidebar alongside the Elements and Globals tabs. The panel includes a live Google SERP preview card (showing the post's OG image or featured image thumbnail, URL breadcrumb, title, and description - all updating in real time as you type), an SEO Title field, a Meta Description field, a Focus Keyword field, and an Advanced tab with Canonical URL, Robots directives (noindex, nofollow, noarchive, nosnippet), and a Cornerstone Content flag. All fields save automatically when you click Elementor's own Update button - no separate save action needed. The panel is hidden for Elementor template post types (elementor_library, landing pages, floating buttons) where per-post SEO data is not applicable. If an AI provider key is configured in Settings, a Generate button appears next to the SEO Title and Meta Description fields to produce AI-written copy using the post title, content, and focus keyword.
* **Bulk Editor - AI generation** - A "Generate SEO for selected" button appears in the Bulk Editor toolbar when one or more rows are checked. Clicking it processes each selected row in sequence, filling any empty SEO Title, Meta Description, and Focus Keyword fields. If an AI provider key is configured it generates copy using the post title and cleaned page content; otherwise it derives values from the post title and first paragraph. Existing field values are never overwritten. Each processed row pulses blue while in progress, turns green when filled by AI, or yellow when filled from page content, so progress is visible throughout.

**Improvements**

* **Character count colour logic** - The character progress bar and counter on SEO Title (optimal 30-60 chars) and Meta Description (optimal 120-160 chars) fields now use three distinct states: yellow when the text is too short to be effective, green when it is within the recommended range, and red when it exceeds the limit. Previously the bar turned green as soon as any character was entered, making it impossible to tell whether the length was actually useful.
* **Homepage SEO - static front page notice** - When WordPress is configured to use a static page as the front page (Settings > Reading), the Homepage SEO section in the plugin's General settings now displays a notice explaining that the page's SEO fields should be edited directly on that page, with a button to open it for editing. Only the Title Separator field remains visible in this state, as it applies site-wide rather than to the front page specifically.
* **Bulk Editor - per-page 30-row option** - The rows-per-page selector now includes a 30-row option alongside the existing 20, 50, 100, and 200 options. The default is 20 rows per page.
* **AI content cleaning** - Shortcodes and excess whitespace are stripped from post content before it is sent to an AI provider or used for content-based fallback generation. This prevents raw shortcode tags such as `[pfc id="62"]` from appearing in generated copy.
* **WordPress core sitemap suppressed** - When the Rank Bix SEO sitemap module is active, WordPress's built-in sitemap (`/wp-sitemap.xml`) is now automatically disabled. Having two sitemaps active at once causes duplicate URLs and confuses search engine crawlers. If the sitemap module is turned off, the WordPress default comes back as normal.

**Bug Fixes**

* **Noindex checkbox out of sync between tabs** - The meta box has a "Noindex this page" checkbox on the SEO tab and a separate noindex checkbox in the Robots grid on the Advanced tab. Both write to the same meta key but were independent in the UI - unchecking one while the other (on a hidden tab) remained checked meant the meta was saved as noindex even though the user had explicitly unchecked it. Both checkboxes now sync instantly when either is changed.

= 1.1.12 =

**Bug Fixes**

* **Duplicate Page - page builder CSS regeneration** - When duplicating a page built with Elementor, Beaver Builder, Bricks, Oxygen, or Divi, the builder's cached CSS (tied to the original post ID) was copied to the duplicate. The builder then skipped regeneration and served stale or mismatched styles on the new post. The CSS cache meta keys (`_elementor_css`, `_fl_builder_cache_ver`, `_bricks_page_styles`, `ct_css_style`, `_et_pb_css`) are now excluded from the duplicate copy, forcing each builder to generate clean, post-ID-correct CSS on first open.

For the full changelog see [rankbix.com/changelog/](https://rankbix.com/changelog/).

== Upgrade Notice ==

= 1.2.4 =
Recommended update. New AI Content module writes SEO-ready draft posts with your own AI key, one at a time or on a schedule. Also adds a Getting Started checklist, a welcome tour, an OpenAI-compatible provider option and much faster page loads.

= 1.2.3 =
Recommended update. Adds Cookie Bar (GDPR cookie consent with Google Consent Mode v2 and Matomo), SEOPress importer, Header & Footer code injector with conditional injection and per-post disable, WordPress 7.1 compatibility, and toolbar improvements.

= 1.2.2 =
Recommended update. New Header & Footer code injector module - inject Google Analytics, Tag Manager, cookie banners, and any custom scripts or styles into the head, body, or footer of every page. CodeMirror editor with live syntax validation.

= 1.2.1 =
Recommended update. New SEO meta box with a live score ring, keyword checks, length bars, content stats and a desktop/mobile SERP preview, plus SEO Title and Description columns in the posts list.

= 1.2.0 =
Major update. New persistent sidebar navigation, dashboard SEO Scores widget with post-type filtering, reorganised Settings tabs, and a fix for the %filename% Image SEO template variable on new uploads.


= 1.1.15 =
Adds five new SEO features including Knowledge Graph schema, sitemap exclusions, archive noindex controls, robots snippet controls, and social profile settings. Includes several bug fixes for the Redirections module and 404 Monitor.

= 1.1.14 =
Recommended update. Rebuilds breadcrumbs with WooCommerce, custom post types, taxonomy, date, and author archive support. Adds a Breadcrumbs settings tab. Fixes a TypeError with Yoast SEO, archive title variables, missing archive meta descriptions, and a homepage title alert on static front pages.

= 1.1.13 =
Recommended update. Adds a live Elementor SEO panel (SERP preview, title, description, focus keyword, robots), AI-powered bulk SEO generation, improved character count colour logic, static front page notice, and fixes the noindex checkbox sync between tabs.

= 1.1.12 =
Bug fix: Duplicate Page now forces page builders (Elementor, Beaver Builder, Bricks, Oxygen, Divi) to regenerate CSS for the new post instead of copying stale cached styles from the original.

= 1.1.11 =
Recommended update. Fixes LLMs.txt HTML entity output, adds sitemap cache busting on term edits and unpublish, IndexNow pings on trash/delete/unpublish, 404 Monitor CSV export, Duplicate Page success notice, and Breadcrumbs untitled fallback.

= 1.1.10 =
Recommended update. Adds Image Alt Audit (inline alt editing, auto-suggest, batch auto-fill), FAQ and HowTo Gutenberg blocks with schema output, and page-builder content extraction for Elementor, Beaver Builder, Bricks, and Oxygen.

= 1.1.9 =
Recommended update. Adds a Features page for module enable/disable, a combined Content Manager page (Bulk SEO Editor + Import SEO), multilingual support for Polylang and WPML with hreflang sitemap alternates, and admin navigation improvements.

= 1.1.8 =
Fixed and update XML Sitemap url - proper sitemap index structure and URL

= 1.1.7 =
Recommended update. Adds 404 Monitor summary cards and daily discovery chart, Bulk SEO Editor coverage progress bars, live Google SERP preview in General Settings, Duplicate Page SEO meta copy option, and redirections bulk delete with pagination.

= 1.1.6 =
Major update. New Sitemap Index with sub-sitemaps, SEO Meta Box post type controls, Data Retention on Uninstall, redesigned dashboard widget, new developer hooks, SEO Score fixes, and security improvements for AI meta generation and Duplicate Page permissions.

= 1.1.5 =
Important update. Fixes Duplicate Page settings overwriting General SEO settings. Adds the new dashboard widget, improves admin toolbar SEO alerts, adds 308 redirect support, and fixes the TOC shortcode custom title issue.

= 1.1.4 =
Adds SEO health alerts to the WordPress toolbar, including warnings for discouraged search engines, plain permalinks, conflicting SEO plugins, missing homepage SEO title, and disabled XML sitemap.

= 1.1.3 =
Bug fix. Title and description template settings (e.g. %post_title% %sep% %site_name%) no longer go blank after saving.

= 1.1.2 =
Recommended update. Settings tab persistence after save, direct hash URL tab links, unified SEO score formula, score tooltip on hover, dashboard 404 and broken links counters, LLMs.txt file status indicator, plugin row meta links, and two uninstall cleanup fixes.

= 1.1.1 =
Maintenance update. Improved Tools settings UI with inline status indicators, manual broken link scan trigger, detailed importer result counts, new-user setup checklist, and minor bug fixes.

= 1.1.0 =
Recommended update. Includes security fixes for Gemini API key exposure and image alt text handling, functional bug fixes for Duplicate Page settings and canonical URLs, performance improvements to the sitemap and AI tab, and four new features: IndexNow, LLMs.txt, 404 Monitor, Broken Link Checker.

= 1.0.0 =
Initial release.

== External Services ==

Rank Bix SEO optionally connects to third-party AI services and search engine ping endpoints.

No data is sent to AI providers unless you configure an API key and use an AI feature, or queue posts in AI Content. Search engine pings can be disabled in settings.

= AI Providers =

Rank Bix SEO never contacts an AI service unless you add that provider's API key in **Rank Bix SEO > Settings > Tools > AI Meta Generator - API Keys** (or define it in wp-config.php). You pay your provider directly; Rank Bix SEO receives nothing.

An AI provider is contacted only when:

* you click an AI button in the post editor, Elementor panel or Bulk Editor (AI meta titles and descriptions),
* you click Test connection, Suggest titles or Generate now in **AI Content**, or add posts to the AI Content queue, which then runs in the background with WP-Cron at the times you chose,
* you open the AI Content connection test or post editor AI tab, which requests the list of models available to your key.

What is sent:

* **AI meta generator:** post title, site name, tone and focus keyword. A plain-text excerpt of the post content is included only while "Allow sending post content to AI providers" is ticked in Settings > Tools.
* **AI Content (post generation):** the focus keyword and optional title you enter, your AI Content brand settings (business name, what you do, audience, tone, language and words to avoid), the names of your categories and most-used tags, and the article outline written in earlier steps. Existing post content is not sent.
* **AI images:** a short text description of the image and your image style setting. The generated image is saved to your Media Library.

Nothing else is sent: no user data, no visitor data and no passwords.

**OpenAI**

* Endpoints: `https://api.openai.com/v1/chat/completions` (text), `https://api.openai.com/v1/images/generations` (images), `https://api.openai.com/v1/models` (model list)
* Terms of Use: https://openai.com/policies/terms-of-use
* Privacy Policy: https://openai.com/policies/privacy-policy

**Anthropic / Claude**

* Endpoints: `https://api.anthropic.com/v1/messages` (text), `https://api.anthropic.com/v1/models` (model list)
* Terms and Usage Policy: https://www.anthropic.com/legal/aup
* Privacy Policy: https://www.anthropic.com/legal/privacy

**Google Gemini / Generative Language API**

* Endpoints: `https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent` (text and images), `https://generativelanguage.googleapis.com/v1beta/models` (model list)
* Terms of Service: https://ai.google.dev/terms
* Privacy Policy: https://policies.google.com/privacy

**Groq**

* Endpoints: `https://api.groq.com/openai/v1/chat/completions` (text), `https://api.groq.com/openai/v1/models` (model list)
* Terms of Use: https://groq.com/terms-of-use/
* Privacy Policy: https://groq.com/privacy-policy/

**Cohere**

* Endpoints: `https://api.cohere.com/v2/chat` (text), `https://api.cohere.com/v1/models` (model list)
* Terms of Use: https://cohere.com/terms-of-use
* Privacy Policy: https://cohere.com/privacy

**OpenAI-compatible provider (optional)**

* Endpoints: `{your base URL}/chat/completions` and `{your base URL}/models`, where the base URL is the one you enter in Settings > Tools (for example OpenRouter, DeepSeek, Mistral, Together, xAI or a local Ollama server). Rank Bix SEO does not choose this service.
* The same data listed above is sent to that service. Its terms and privacy policy are those of the provider you choose.

**Source link check (AI Content)**

* When "Cite one trusted external source" is on (Content defaults > Article), the AI suggests up to 3 source pages for each generated post. Before a link is added, Rank Bix SEO sends a HEAD request (or a small GET if HEAD is refused) to each suggested https URL to confirm the page exists. Only the request itself is sent: no post content, user data or cookies. Turn the option off to stop these checks.
* Destinations: the third-party pages the AI suggested. Rank Bix SEO does not choose or control them.

= Search Engine Pings =

When a post is published and the Auto-ping setting is enabled, Rank Bix SEO sends a lightweight HTTP GET request to notify search engines of the updated sitemap.

Only the public sitemap URL is transmitted. No post content, user data, or private content is sent.

* Google Ping: `https://www.google.com/ping?sitemap=<your-sitemap-url>`
* Bing Ping: `https://www.bing.com/ping?sitemap=<your-sitemap-url>`

You can disable automatic pings at **Rank Bix SEO → Settings → Sitemap → Auto-pings Google & Bing on publish**.

Google Privacy Policy: https://policies.google.com/privacy
Microsoft Privacy Statement: https://privacy.microsoft.com/en-us/privacystatement

= IndexNow =

When the IndexNow feature is enabled and a post or page is published or updated, Rank Bix SEO sends a single HTTP POST request to the IndexNow API endpoint to notify participating search engines (Bing, Yandex, and others) of the updated URL.

* Endpoint: `https://api.indexnow.org/indexnow`
* Data sent: your site hostname, a plugin-generated verification key, the URL of the verification key file, and the URL of the published/updated post or page. No post content or user data is sent.
* When: only on post/page publish or update, and only if IndexNow is enabled in **Rank Bix SEO → Settings → Tools → IndexNow**.

IndexNow is an open protocol. The `api.indexnow.org` endpoint is operated by Microsoft. Submitted URLs are shared with all IndexNow-participating search engines.

IndexNow Privacy Policy: https://www.indexnow.org/privacypolicy
Microsoft Privacy Statement: https://privacy.microsoft.com/en-us/privacystatement

= Broken Link Checker =

When the Broken Link Checker feature is enabled, Rank Bix SEO runs a background cron job that sends HTTP HEAD requests to external URLs found in your post content to check whether those links are still reachable.

* Data sent: a standard HTTP HEAD request to each external URL found in your published post content. No post content, user data, or authentication credentials are included in these requests. The requests appear as ordinary browser-like HEAD requests to the destination server.
* When: only via a background WP-Cron job (runs twice daily, 5 posts per run). The feature is **disabled by default** and must be explicitly enabled in **Rank Bix SEO → Settings → Tools → Broken Link Checker**.
* Destinations: any external URLs present in your own published post content. These are third-party URLs you have already linked to; Rank Bix SEO does not choose or control them.

No data from the broken link check is transmitted to Rank Bix SEO or any service operated by the plugin developer. Results are stored only in your own WordPress database.

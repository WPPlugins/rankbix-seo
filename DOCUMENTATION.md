# Rank Bix SEO — Plugin Documentation

**Version:** 1.1.5  
**License:** GPL-2.0 (Free Forever)  
**Requires WordPress:** 6.0+  
**Requires PHP:** 7.4+

---

## Table of Contents

1. [Overview](#1-overview)
2. [Installation](#2-installation)
3. [Dashboard](#3-dashboard)
4. [Settings](#4-settings)
   - [General](#41-general)
   - [Social](#42-social)
   - [Sitemap](#43-sitemap)
   - [Advanced](#44-advanced)
   - [Local Business](#45-local-business)
   - [Tools](#46-tools)
5. [Post / Page Editor Meta Box](#5-post--page-editor-meta-box)
6. [Redirections](#6-redirections)
7. [404 Monitor](#7-404-monitor)
8. [Bulk SEO Editor](#8-bulk-seo-editor)
9. [Duplicate Page](#9-duplicate-page)
10. [Import SEO Data](#10-import-seo-data)
11. [Admin Toolbar](#11-admin-toolbar)
12. [SEO Health Alerts](#12-seo-health-alerts)
13. [WordPress Dashboard Widget](#13-wordpress-dashboard-widget)
14. [Shortcodes](#14-shortcodes)
15. [Developer Functions](#15-developer-functions)
16. [Frequently Asked Questions](#16-frequently-asked-questions)

---

## 1. Overview

Rank Bix SEO is a lightweight, practical, and fully featured SEO plugin for WordPress. It gives you everything you need to manage on-page SEO without unnecessary bloat.

**Core features at a glance:**

| Feature | Description |
|---|---|
| Meta Title & Description | Custom SEO metadata per post with global templates |
| Open Graph & Twitter Cards | Full social sharing metadata control |
| XML & HTML Sitemaps | Auto-generated, cached, with auto-ping |
| Google News Sitemap | Separate news sitemap at `/news-sitemap.xml` |
| Schema / JSON-LD | Structured data for articles, products, FAQs, local business |
| Image SEO | Auto-fills missing alt and title attributes |
| Keyword Analysis | Focus keyword scoring in the post editor (11-point check) |
| Breadcrumbs | Shortcode and template function with JSON-LD output |
| Redirections | 301/302/307/308 redirect manager with CSV import/export |
| Bulk SEO Editor | Edit SEO fields for many posts at once |
| Duplicate Page | Clone posts/pages with full SEO data copying |
| IndexNow | Instant search engine pings on publish/update |
| LLMs.txt | Serves `/llms.txt` for AI systems; optional AI crawler blocking |
| 404 Monitor | Logs 404 errors to a database table, up to 500 entries |
| Broken Link Checker | Background cron checks for broken external links |
| AI Meta Generator | AI-generated titles and descriptions via your own API keys |
| Table of Contents | Auto-generated TOC from H2/H3 headings |
| SEO Health Alerts | Red toolbar alerts for critical SEO issues |
| Dashboard Widget | WP Admin overview widget with health status and stats |
| Import SEO Data | Migrate from Yoast SEO, Rank Math, All in One SEO |

---

## 2. Installation

1. Upload the `rankbix-seo` folder to `/wp-content/plugins/`.
2. Activate the plugin via **Plugins → Installed Plugins**.
3. Go to **Rank Bix SEO** in the WordPress admin sidebar.
4. Configure your settings at **Rank Bix SEO → Settings**.
5. Edit any post or page to set per-post SEO data in the meta box.

**Getting started checklist (shown on the Dashboard on first activation):**

- [ ] Set your homepage SEO title *(Settings → General)*
- [ ] Enable the XML Sitemap *(Settings → Sitemap)*
- [ ] Enable IndexNow *(Settings → Tools)*

---

## 3. Dashboard

**Path:** Rank Bix SEO → Dashboard

The dashboard gives you a snapshot of your site at a glance.

### Stats Row

| Stat | What it shows |
|---|---|
| Published Posts | Count of published posts |
| Published Pages | Count of published pages |
| Active Redirects | Count of enabled redirect rules |
| 404 Errors | Total logged 404 hits (orange when > 0) — links to the 404 log |
| Broken Links | Count of detected broken external links (orange when > 0) |

404 Errors and Broken Links only appear when their respective features are enabled in Settings → Tools.

### Module Status

Shows On/Off status for every feature module:

- Meta Title & Description
- Open Graph & Twitter Cards
- XML Sitemap
- Schema / JSON-LD
- Image SEO
- Keyword Analysis
- Breadcrumbs
- Duplicate Page
- Redirections
- Bulk SEO Editor
- IndexNow
- LLMs.txt
- 404 Monitor
- Broken Link Checker

### Quick Actions

- Open Settings
- Manage Redirections
- Bulk SEO Editor
- View Sitemap *(only shown when sitemap is enabled)*

### Site Info

Displays plugin version, license, site URL, WordPress version, and PHP version.

---

## 4. Settings

**Path:** Rank Bix SEO → Settings

Settings are split across six tabs. The active tab is remembered across saves via `sessionStorage`. You can also deep-link to a tab directly using the URL hash, e.g. `admin.php?page=rankbix-seo-settings#advanced`.

---

### 4.1 General

#### Homepage SEO

| Field | Description |
|---|---|
| **Homepage Title** | Custom SEO title for the home page. Falls back to the site name if left blank. |
| **Title Separator** | Character placed between post title and site name (default: `–`). Shown as: Post Title – Site Name. |
| **Homepage Meta Description** | Meta description for the home page. Recommended length: 120–160 characters. |

#### Content Analysis

| Field | Description |
|---|---|
| **Enable focus keyword analysis** | Enables the 11-point keyword analysis panel in the post editor meta box. Turn off to hide the analysis tab site-wide. |
| **Breadcrumb Separator** | Character used between breadcrumb items (default: ` › `). |

**Breadcrumb usage:**
- Template function: `<?php rankbix_seo_breadcrumbs(); ?>`
- Shortcode: `[rankbix_seo_breadcrumbs]`

#### Title & Description Templates

Default title templates for each public post type and taxonomy archives. Used as the SEO title when a post has no custom SEO title set.

**Available variables:**

| Variable | Output |
|---|---|
| `%post_title%` | The post title |
| `%site_name%` | Your site name |
| `%sep%` | The title separator |
| `%category%` | The primary category |
| `%author%` | The post author name |
| `%year%` | The publication year |
| `%excerpt%` | A short post excerpt |
| `%term_title%` | The taxonomy term name (for archives) |

**Example:** `%post_title% %sep% %site_name%` → `My Post Title – My Site`

Templates are set per post type (Post, Page, and any public custom post types) plus a shared Taxonomy Archives template.

---

### 4.2 Social

**Path:** Settings → Social

#### Open Graph & Twitter Cards

| Field | Description |
|---|---|
| **Default OG / Social Image** | Fallback image used in Open Graph and Twitter Card tags when no post-specific or featured image is found. Recommended size: 1200×630px. |
| **Twitter Card Type** | `Summary Large Image` (default, shows a large card) or `Summary` (small thumbnail). |

**Image priority order:** Custom OG image per post → Featured image → First content image → Default image set here.

---

### 4.3 Sitemap

**Path:** Settings → Sitemap

| Field | Description |
|---|---|
| **Enable Sitemap** | Master toggle. Enables or disables all sitemap generation. |
| **Sitemap Format** | Choose between XML only, HTML only, or Both. |
| **Auto-pings Google & Bing on publish** | When enabled, automatically notifies Google and Bing when content is published or updated. |

**Sitemap URLs:**

| Sitemap | URL |
|---|---|
| XML Sitemap | `/sitemap.xml` |
| HTML Sitemap | `/html-sitemap/` |
| Google News Sitemap | `/news-sitemap.xml` |

**HTML Sitemap shortcode:**

```
[rankbix_seo_sitemap]
[rankbix_seo_sitemap show_tags="0" columns="3" orderby="date"]
```

> If your sitemap returns 404, go to **Settings → Permalinks** and click Save to refresh WordPress rewrite rules.

---

### 4.4 Advanced

**Path:** Settings → Advanced

#### Site Verification Tags

Paste the verification code (the `content="..."` value only) from each webmaster tool.

| Field | Where to get it |
|---|---|
| **Google Search Console** | Google Search Console → Add property → HTML tag |
| **Bing Webmaster Tools** | Bing Webmaster → Add site → HTML meta tag |
| **Pinterest** | Pinterest Settings → Claim website → HTML tag |
| **Yandex Webmaster** | Yandex Webmaster → Add site → HTML meta tag |

The verification meta tag is output automatically in your site `<head>`.

#### Robots & Indexing

| Field | Default | Description |
|---|---|---|
| **Noindex search result pages** | On | Adds a `noindex` meta tag to WordPress internal search result pages (`?s=`). Recommended — search pages have no unique SEO value and waste crawl budget. |
| **Noindex date & author archives** | On | Adds a `noindex` meta tag to date archives (`/2024/01/`) and author archive pages (`/author/name/`). Recommended for most sites — these pages duplicate content already found on your posts and categories. |
| **Custom robots.txt rules** | Empty | Additional rules appended to your site's `/robots.txt`. Enter one block per user-agent. Example: `User-agent: GPTBot` / `Disallow: /` |

> The sitemap URL is automatically added to `/robots.txt`.

#### Admin Toolbar

| Field | Default | Description |
|---|---|---|
| **Show SEO alert badges in the admin toolbar** | On | When enabled, SEO issue alerts appear inside the Rank Bix SEO toolbar menu. Uncheck to hide alert items while keeping the toolbar menu itself visible. |

The Rank Bix SEO toolbar menu is always visible to administrators regardless of this setting.

#### AI Meta Generator — API Keys

Add API keys for any AI providers you want to use. Only providers with a key set will appear in the post editor.

| Provider | Key format | Pricing |
|---|---|---|
| **Claude** (Anthropic) | `sk-ant-api03-...` | Paid |
| **ChatGPT** (OpenAI) | `sk-proj-...` | Paid |
| **Google Gemini** | `AIzaSy...` | Free tier available |
| **Groq** | `gsk_...` | Free (fastest) |
| **Cohere** | `...` | Free tier (1,000 req/month) |

Keys are stored in your WordPress database (`wp_options`) using the same mechanism as all other plugin settings — protected by WordPress authentication. They are never exposed in HTML output, logs, or API responses. For additional hardening, define keys as PHP constants in `wp-config.php` instead of entering them in the settings UI.

| Field | Description |
|---|---|
| **Allow sending post content** | When enabled (default), the post body is sent alongside the title to improve AI output quality. Disable to send only the post title. |

#### Preferred AI Models (site default)

Set a site-wide default model per provider. The post editor pre-selects these when generating titles/descriptions.

| Provider | Available models |
|---|---|
| OpenAI | `gpt-4o-mini`, `gpt-4o` |
| Claude | `claude-haiku-4-5`, `claude-sonnet-4-5` |
| Google Gemini | `gemini-1.5-flash`, `gemini-1.5-pro` |
| Groq | `llama3-8b-8192`, `llama3-70b-8192` |
| Cohere | `command-r` |

Leave set to `(auto)` to let the plugin auto-detect available models for your key.

---

### 4.5 Local Business

**Path:** Settings → Local Business

Optional. Fill in these fields to output LocalBusiness schema / JSON-LD on your site.

| Field | Description |
|---|---|
| **Business Name** | Your business name as it should appear in search results |
| **Business Type** | Schema type: `LocalBusiness`, `Restaurant`, `Store`, `MedicalBusiness`, `LegalService`, `FinancialService`, `Hotel`, `AutoDealer` |
| **Phone** | Contact phone number |
| **Street Address** | Full street address |
| **City** | City name |
| **Country Code** | Two-letter ISO country code (e.g. `US`, `GB`) |

---

### 4.6 Tools

**Path:** Settings → Tools

#### IndexNow

Instantly notifies Bing, Yandex, and all IndexNow-participating search engines when you publish or update content. No API account is required — the plugin auto-generates and serves the required key verification file.

| Field | Description |
|---|---|
| **Enable IndexNow pings on publish / update** | Toggles IndexNow on or off (default: On) |
| **Your IndexNow Key** | Auto-generated unique key. Verification file served at `/{key}.txt` |

#### LLMs.txt

Serves a `/llms.txt` file at your domain root describing your site to AI systems (ChatGPT, Claude, Perplexity, etc.).

| Field | Description |
|---|---|
| **Serve /llms.txt** | Enables or disables the file (default: On) |
| **LLMs.txt Content** | Editable text area in Markdown format. Leave blank to use the auto-generated default. |
| **Block common AI crawlers via robots.txt** | Adds `Disallow: /` entries for GPTBot, Claude-Web, CCBot, Bytespider, PerplexityBot, and others (default: Off) |

A file status indicator shows whether the physical `llms.txt` file exists at the WordPress root (green ✓ or red ✗).

#### 404 Monitor

Logs all 404 errors to a dedicated database table for review and redirect creation.

| Field | Description |
|---|---|
| **Log 404 errors** | Enables the monitor (default: On). Stores up to 500 URLs; oldest entries are auto-pruned. |

Click **View 404 Log →** to go to the 404 Monitor page. From there, clicking **+ Redirect** on any row pre-fills the Redirections form with that URL.

#### Broken Link Checker

Checks external links in published post content in the background using HTTP HEAD requests.

| Field | Description |
|---|---|
| **Enable background broken link checker** | Enables the checker (default: Off). Runs via WP-Cron twice daily, 5 posts per run. Stores up to 50 broken links. |
| **Run Scan Now** | Triggers an immediate scan (only visible when the checker is enabled) |

---

## 5. Post / Page Editor Meta Box

The **Rank Bix SEO** meta box appears in the post/page editor below the content area. It is available on all public post types including WooCommerce products and custom post types.

### SEO Tab

| Field | Description |
|---|---|
| **SEO Title** | Custom SEO title for this post. Falls back to the template if left blank. Character counter shown. |
| **Meta Description** | Custom meta description. Character counter shown. Recommended: 120–160 characters. |
| **Focus Keyword** | The primary keyword you are targeting. Drives the keyword analysis scoring. |
| **Canonical URL** | Custom canonical URL. Leave blank to use the default (current post URL). |

### Robots Tab

Per-post robot control settings:

| Field | Description |
|---|---|
| **noindex** | Prevents this specific post from being indexed by search engines |
| **nofollow** | Tells search engines not to follow links on this page |
| **noarchive** | Prevents search engines from caching the page |
| **nosnippet** | Prevents search engines from showing a text snippet in results |

### Social Tab

| Field | Description |
|---|---|
| **OG Title** | Custom Open Graph title (overrides SEO title for social sharing) |
| **OG Description** | Custom Open Graph description |
| **OG Image** | Custom social sharing image for this post |

### Schema Tab

Set the Schema type for this post and add structured data:

- **Schema type** per post (Article, BlogPosting, Product, HowTo, FAQ, etc.)
- **FAQ schema** — add question/answer pairs directly in the editor
- **HowTo schema** — add steps directly in the editor

### AI Meta Generator Tab

Generate SEO titles and meta descriptions using your configured AI providers.

| Control | Description |
|---|---|
| **Provider dropdown** | Select an AI provider (only providers with a key set are shown) |
| **Model dropdown** | Select a model, or use the site default |
| **Tone of voice** | Choose a tone (professional, friendly, casual, etc.) |
| **Generate Title + Description** | Generates both fields at once |
| **Title Only** | Generates only the SEO title |
| **Description Only** | Generates only the meta description |
| **Use This Title / Use This Description** | Applies the generated text to the relevant field |

### Analysis Tab (Keyword Analysis)

Displays an 11-point SEO score for the current post based on the focus keyword:

| Check | What is evaluated |
|---|---|
| Keyword in title | Focus keyword appears in the SEO title |
| Keyword in description | Focus keyword appears in the meta description |
| Keyword in content | Focus keyword appears in the post body |
| Keyword in first paragraph | Focus keyword appears early in the content |
| Keyword in URL | Focus keyword appears in the post slug |
| Internal links | Post contains at least one internal link |
| Images with alt text | All images have alt text |
| Featured image | Post has a featured image |
| Content length | Post body has adequate length |
| Title length | SEO title is within the recommended character range |
| Description length | Meta description is within the recommended character range |

The same score is shown in the post listing SEO Score column (green ≥ 70, orange 40–69, red < 40, grey = no keyword set).

### Table of Contents Tab

| Field | Description |
|---|---|
| **Enable TOC for this post** | Auto-generates a table of contents from H2 and H3 headings |
| **TOC Title** | Custom heading above the TOC (default: "Table of Contents"). This title is also used when inserting the TOC via shortcode without a `title` attribute. |

---

## 6. Redirections

**Path:** Rank Bix SEO → Redirections

Manage URL redirects without a separate plugin.

### Adding a Redirect

| Field | Description |
|---|---|
| **From URL** | The old URL path (relative, e.g. `/old-page/`) |
| **To URL** | The destination URL (relative or absolute) |
| **Type** | 301 Permanent, 302 Temporary, 307 Strict Temporary, or 308 Permanent (preserves request method) |
| **Notes** | Optional internal note about why the redirect exists |
| **Enabled** | Toggle to enable or disable this redirect without deleting it |

### Redirect List

The list shows all configured redirects with:
- From → To URLs
- Redirect type
- Hit counter (how many times the redirect has been used)
- Enabled/disabled toggle
- Edit and delete actions

### CSV Import / Export

- **Export** — downloads all redirects as a CSV file
- **Import** — uploads a CSV to bulk-import redirects (merges with existing)

### Debug Mode

Append `?rankbix_seo_debug_redirect=1` to any URL. Logged-in administrators will see redirect match details instead of being redirected — useful for testing.

---

## 7. 404 Monitor

**Path:** Rank Bix SEO → 404 Monitor

Logs 404 error requests to a database table.

### 404 Log Columns

| Column | Description |
|---|---|
| **URL** | The requested URL that returned 404 |
| **Referrer** | Where the visitor came from (if available) |
| **Hits** | Number of times this URL was requested |
| **Last Seen** | Date/time of the most recent 404 hit |
| **Actions** | + Redirect (pre-fills Redirections form) / Delete |

The log stores up to 500 entries. When the limit is reached, the oldest entries are automatically pruned.

Enable or disable the monitor at **Settings → Tools → 404 Monitor**.

---

## 8. Bulk SEO Editor

**Path:** Rank Bix SEO → Bulk SEO

Edit SEO data across many posts at once without opening each post individually.

### Filters

| Filter | Description |
|---|---|
| **Post Type** | Filter by posts, pages, products, or custom post types |
| **Post Status** | Filter by published, draft, etc. |
| **Missing SEO Title** | Show only posts without a custom SEO title |
| **Missing Description** | Show only posts without a meta description |
| **Missing Keyword** | Show only posts without a focus keyword |

### Editable Columns

| Column | Description |
|---|---|
| **Title** | Post title (read-only reference) |
| **SEO Title** | Editable SEO title field with live character counter |
| **Meta Description** | Editable meta description field with live character counter |
| **Focus Keyword** | Editable focus keyword field |
| **Noindex** | Toggle noindex on or off per post |
| **SEO Score** | Live colour-coded score badge based on the 11-point check |

Changes are saved per-row immediately without a page reload.

---

## 9. Duplicate Page

**Path:** Rank Bix SEO → Duplicate Page *(settings)*

Clone posts and pages with one click. The duplicate link appears in the post listing row actions and optionally in the admin bar or post edit screen.

### Duplicate Page Settings

| Setting | Description |
|---|---|
| **Enable Duplicate Page** | Master toggle (default: On) |
| **Allowed User Roles** | Which user roles can see and use the duplicate action |
| **Supported Post Types** | Which post types show the duplicate option |
| **Duplicate Link Location** | Show in row actions, post edit toolbar, or both |
| **Duplicated Post Status** | Status of the cloned post: Draft (default), Published, or same as original |
| **Redirect after duplicate** | Whether to redirect to the new duplicate's edit screen |
| **Title prefix** | Text prepended to the duplicate title (e.g. `Copy of`) |
| **Title suffix** | Text appended to the duplicate title |
| **Copy custom SEO meta** | Copies Rank Bix SEO title, description, keyword, schema settings |
| **Copy custom fields** | Copies post meta (custom fields) |
| **Copy taxonomies** | Copies categories, tags, and custom taxonomies |
| **Keep original author** | Keeps the original author instead of assigning the logged-in user |

---

## 10. Import SEO Data

**Path:** Rank Bix SEO → Import SEO

Migrate SEO data from another plugin. The importer runs in the background and shows a summary of how many records were transferred.

### Supported Source Plugins

- Yoast SEO
- Rank Math
- All in One SEO

### Data Transferred

| Data type | Description |
|---|---|
| SEO Titles | Custom post-level SEO titles |
| Meta Descriptions | Custom meta descriptions |
| Focus Keywords | Focus keyword / primary keyword |
| Canonical URLs | Custom canonical URL overrides |
| Noindex settings | Posts marked noindex in the source plugin |

The importer reports exact counts of imported, skipped, and failed records after each run.

---

## 11. Admin Toolbar

Rank Bix SEO adds a quick-access menu to the WordPress admin bar (top bar), visible on both the admin backend and the frontend for logged-in administrators. The menu is always present and cannot be hidden.

### Main Menu Items

| Item | Links to |
|---|---|
| Dashboard | Rank Bix SEO Dashboard |
| Settings | Settings → General tab |
| Redirections | Redirections manager |
| Sitemap | Sitemap settings |
| Bulk SEO | Bulk SEO Editor |
| 404 Monitor | 404 log *(only shown when monitor is enabled)* |

### External Tools Submenu

One-click links to external SEO tools, pre-filled with the current page URL on the frontend:

| Tool | URL |
|---|---|
| Google PageSpeed Insights | `pagespeed.web.dev/analysis?url=...` |
| Google Rich Results Test | `search.google.com/test/rich-results?url=...` |
| Google Search Console | `search.google.com/search-console` |
| Facebook Sharing Debugger | `developers.facebook.com/tools/debug/?q=...` |
| Schema Markup Validator | `validator.schema.org/#url=...` |

### SEO Health Alerts (inside the menu)

When SEO issues are detected, alert items appear at the bottom of the toolbar dropdown (separated by a divider). Each alert links directly to the relevant fix and shows a tooltip on hover. Alerts disappear automatically when the issue is resolved.

To hide alerts, uncheck **Show SEO alert badges in the admin toolbar** in **Settings → Advanced → Admin Toolbar**.

---

## 12. SEO Health Alerts

Critical SEO issues are detected automatically and displayed as items inside the Rank Bix SEO toolbar menu — visible on all admin screens and on the frontend for administrators. Alerts link directly to the relevant fix and disappear once the issue is resolved.

| Alert | Trigger condition | Fix link |
|---|---|---|
| **Search Engines: Blocked** | WordPress "Discourage search engines" setting is enabled | Settings → Reading |
| **SEO: Plain Permalinks** | Permalink structure is set to Plain (`?p=123`) | Settings → Permalinks |
| **SEO: Plugin Conflict** | Yoast SEO, Rank Math, or All in One SEO is active alongside Rank Bix SEO | Plugins |
| **SEO: No Home Title** | Homepage SEO title is not set in Rank Bix SEO settings | Rank Bix SEO → Settings → General |
| **SEO: Sitemap Off** | XML sitemap is disabled | Rank Bix SEO → Settings → Sitemap |

No configuration is required. Alerts appear only when the issue exists and are shown only to users with `manage_options` capability (administrators). To disable alert items, see **Settings → Advanced → Admin Toolbar**.

---

## 13. WordPress Dashboard Widget

A **Rank Bix SEO Overview** widget appears on the WordPress admin dashboard (**WP Admin → Dashboard**) automatically after activation. It gives you a quick health check and navigation shortcuts without leaving the dashboard.

### SEO Health

| State | Display |
|---|---|
| No issues detected | Green "SEO health looks good — no critical issues found." banner |
| Issues found | Red-dot list of issues, each linking directly to the fix |

The same five checks used by the Admin Toolbar alerts are run here: search engine visibility, permalink structure, conflicting SEO plugins, missing homepage title, and disabled XML sitemap.

### Stats Row

| Stat | Behaviour |
|---|---|
| Posts | Published post count — links to Posts list |
| Pages | Published page count — links to Pages list |
| Redirects | Active redirect rules — links to Redirections manager |
| 404 Errors | Logged 404 hits — shown only when 404 Monitor is enabled; turns red when > 0 |
| Broken Links | Detected broken links — shown only when Broken Link Checker is enabled; turns red when > 0 |

### Quick Actions

Buttons for Settings, Redirections, 404 Monitor *(hidden when disabled)*, and Bulk SEO Editor.

### Widget Footer

A grey footer bar with three external links:

- **Documentation** — WordPress.org plugin page
- **Support** — WordPress.org support forum
- **⭐ Rate Plugin** — WordPress.org reviews page

---

## 14. Shortcodes

### `[rankbix_seo_toc]`

Renders the Table of Contents at the location of the shortcode instead of auto-inserting it.

```
[rankbix_seo_toc]
[rankbix_seo_toc title="In This Article" depth="2" min="3"]
```

**Optional attributes:**

| Attribute | Default | Description |
|---|---|---|
| `title` | *(TOC Title from meta box, or "Table of Contents")* | Heading shown above the TOC. If omitted, uses the custom title saved in the post's TOC meta box field. |
| `depth` | `3` | Maximum heading depth (2 = H2 only, 3 = H2+H3) |
| `min` | `2` | Minimum number of headings required before the TOC is rendered |

> The TOC CSS is enqueued automatically when the shortcode is present on the page.

---

### `[rankbix_seo_sitemap]`

Renders an HTML sitemap on any page or post.

```
[rankbix_seo_sitemap]
```

**Optional attributes:**

| Attribute | Default | Description |
|---|---|---|
| `show_tags` | `1` | Set to `0` to hide the Tags section |
| `columns` | `2` | Number of columns for the sitemap layout |
| `orderby` | `title` | Order posts by `title`, `date`, or `modified` |

**Example:**

```
[rankbix_seo_sitemap show_tags="0" columns="3" orderby="date"]
```

---

### `[rankbix_seo_breadcrumbs]`

Renders a breadcrumb trail at the location of the shortcode.

```
[rankbix_seo_breadcrumbs]
```

The breadcrumb separator is set globally in **Settings → General → Breadcrumb Separator**.

---

## 15. Developer Functions

### Breadcrumbs

Add breadcrumbs directly inside a theme template file:

```php
<?php rankbix_seo_breadcrumbs(); ?>
```

This outputs the same breadcrumb trail as the shortcode, with BreadcrumbList JSON-LD schema included.

### Redirect Debug

Append `?rankbix_seo_debug_redirect=1` to any URL to see redirect match information for that URL (administrators only, does not redirect):

```
https://yoursite.com/old-page/?rankbix_seo_debug_redirect=1
```

---

## 16. Frequently Asked Questions

**Does Rank Bix SEO work with WooCommerce?**  
Yes. WooCommerce products are supported in the post editor meta box, Bulk SEO Editor, sitemap, and schema features.

**Does it support custom post types?**  
Yes. All public custom post types with a UI are supported in the SEO meta box, sitemap, and bulk editor.

**Will it slow down my site?**  
No. The XML sitemap is cached, AI model lists are loaded on demand, and redirects use a dedicated database table with a fast lookup process. No scripts or styles are loaded on the frontend beyond what is needed.

**Can I use multiple AI providers?**  
Yes. You can add API keys for any number of providers. The post editor shows all providers that have a key configured.

**Is any data sent to AI providers automatically?**  
No. Data is only sent when you manually click an AI generation button. You can also disable post content sharing in Settings → Advanced so that only the post title is sent.

**Can I stop the plugin from pinging search engines on publish?**  
Yes. Uncheck **Auto-pings Google & Bing on publish** in Settings → Sitemap. To also disable IndexNow pings, uncheck **Enable IndexNow pings** in Settings → Tools.

**Can I run Rank Bix SEO alongside Yoast SEO or Rank Math?**  
Not recommended. Running two SEO plugins simultaneously produces duplicate meta tags, competing sitemaps, and conflicting schema output. The SEO Health Alert system will warn you if a conflict is detected. Use the Import feature to migrate your data and then deactivate the other plugin.

**What happens when I deactivate or uninstall the plugin?**  
Deactivating removes all plugin functionality but leaves your settings in the database. Uninstalling removes all plugin options and database tables. The `llms.txt` file at the WordPress root is also deleted on uninstall.

**Where is the redirect debug tool?**  
Visit any URL on your site and append `?rankbix_seo_debug_redirect=1`. Logged-in administrators see redirect match details instead of being redirected.

**My sitemap returns a 404 — how do I fix it?**  
Go to **Settings → Permalinks** and click Save. This flushes WordPress rewrite rules and registers the sitemap URLs correctly.

---

---

### Redirect Type Reference

| Type | Name | Use case |
|---|---|---|
| **301** | Permanent | Page moved forever. Passes SEO link equity to the new URL. Use for most redirects. |
| **302** | Temporary | Page moved temporarily. No SEO equity passed. Use for A/B tests or temporary maintenance. |
| **307** | Strict Temporary | Same as 302 but browser must repeat the request with the same HTTP method (POST stays POST). |
| **308** | Permanent (keeps method) | Same as 301 but the request method is preserved. Use when redirecting form submissions or API endpoints permanently. |

> Avoid chaining redirects (A → B → C). Each extra hop adds latency and dilutes SEO equity. Use the debug tool (`?rankbix_seo_debug_redirect=1`) to verify matches before going live.

---

*Documentation for Rank Bix SEO v1.1.5 — [WordPress.org Plugin Page](https://wordpress.org/plugins/rankbix-seo/)*


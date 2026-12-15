# RobArt Metaphrii User Manual

**Version 0.3.3** | [Support](https://robart-illustration.eu/plugins-wordpress-development/)

---

## Table of Contents

1. [Introduction](#introduction)
2. [Installation & Setup](#installation--setup)
3. [Languages](#languages)
4. [Scanner](#scanner)
5. [Translations](#translations)
6. [Converter (Import / Export)](#converter-import--export)
7. [Design — Language Switcher](#design--language-switcher)
8. [Settings](#settings)
9. [Metaphrii Pro](#metaphrii-pro)
10. [FAQ](#faq)

---

## Introduction

RobArt Metaphrii makes your WordPress site multilingual. It scans your content for translatable strings, provides a clean translation editor, and displays a language switcher to your visitors — all without touching your theme.

It translates your site into as many languages as you like, with a string scanner, a translation editor, a Dropdown language switcher with full design controls, and CSV/PO/JSON import and export.

[Back to top](#table-of-contents)

---

## Installation & Setup

### Installing the Plugin

1. Upload the `robart-metaphrii` folder to `/wp-content/plugins/`
2. Activate via **Plugins → Installed Plugins**
3. The setup wizard launches automatically on first activation

### Setup Wizard

The wizard walks you through:

- **Database setup** — creates the required tables
- **Source language** — the language your content is written in
- **First target language** — the first language you want to translate into

You can skip the wizard and configure everything manually via the admin menu.

[Back to top](#table-of-contents)

---

## Languages

**RobArt Metaphrii → Languages**

### Adding a Language

1. Click **Add Language**
2. Search for the language by name or code
3. Select it from the list — flag, native name, and code are populated automatically
4. Click **Save**

### Source Language

Your source language is the language your content is written in. Mark it by clicking the flag icon on its row. The source language is not translated — it is the reference all other translations are made from.

### Reordering Languages

Drag and drop the handle on the left of each language row to reorder. The order determines how languages appear in the switcher.

### Removing a Language

Click the trash icon on a language row. This removes the language and all its translations permanently.

[Back to top](#table-of-contents)

---

## Scanner

**RobArt Metaphrii → Scanner**

The scanner reads your posts, pages, and custom post types and extracts translatable strings — titles, content, and excerpts.

### Running a Scan

1. Select the post types to scan using the checkboxes
2. Click **Start Scan**
3. The scanner processes each post and adds new strings to the translation queue

### Scan Results

After scanning, new strings appear in the Translations panel with status **Untranslated**. Strings already in the database are not duplicated.

### Re-scanning

Run the scanner again at any time to pick up new or updated content. Existing translations are preserved.

[Back to top](#table-of-contents)

---

## Translations

**RobArt Metaphrii → Translations**

### The Translation Editor

Each string appears as a row with:
- The **source text** on the left
- A **textarea for each active language**
- A **status indicator** per language (coloured icon)
- **Save**, **Approve**, and **Delete** action buttons

### Translation Statuses

| Status | Meaning |
|--------|---------|
| Untranslated | No translation entered yet |
| Draft | Translation entered but not finalised |
| Needs Review | Flagged for checking |
| Complete | Approved and live |

### Saving a Translation

Type in the textarea and click away (blur) — the translation saves automatically. Status is set to **Complete**.

### Approving a Translation

Click the green tick (✓) button to mark a translation as approved/complete without re-typing.

### Filtering

Use the tabs at the top to filter by status: All, Untranslated, Draft, Needs Review, Complete.

Use the search box to find strings by source text.

[Back to top](#table-of-contents)

---

## Converter (Import / Export)

**RobArt Metaphrii → Converter**

### Exporting Translations

1. Click the **Export** tab
2. Select the format (CSV, POT or JSON) and how to package it: a plain file, ZIP or GZIP
3. Click **Export** — the file downloads immediately

### Importing Translations

1. Click the **Import** tab
2. Drag and drop your file onto the drop zone, or click to browse
3. Supported formats: CSV, PO/POT or JSON, as a plain file or inside a ZIP or GZIP
4. Click **Import** — strings and translations are merged into the database

### Google Sheets Workflow

For bulk translation using Google's free GOOGLETRANSLATE formula:

1. Export your strings as **CSV**
2. Open the CSV in Google Sheets (**File → Import**)
3. In the next empty column, type the formula:
   `=GOOGLETRANSLATE(A3, "en-GB", "fr")` — adjust column and language codes
4. Drag the formula down to cover all rows
5. Select the translated column → **Edit → Copy** → **Paste Special → Values only**
6. Download as CSV (**File → Download → CSV**)
7. Import back into RobArt Metaphrii via the Converter

Click the **Google Sheets Tutorial** button in the Converter for a step-by-step guide with a video walkthrough.

[Back to top](#table-of-contents)

---

## Design — Language Switcher

**RobArt Metaphrii → Design**

### Switcher Types

The **Dropdown** switcher shows the current language as a button; click it to reveal the list of languages.

### Placement

- **Shortcode** — place `[ramph_switcher]` anywhere, or `echo do_shortcode('[ramph_switcher]');` in a theme template
- **Nav Menu** — injected into a WordPress nav menu as a menu item
- Choose **Header** or **Footer** location
- Select which registered menu to inject into
- Set left or right alignment

> Note: Footer placement requires your theme to have a registered footer menu location. RobArt Metaphrii detects this automatically and disables the footer option if unsupported.

### Design Controls

Each switcher type has relevant controls:

- **Colours** — background, text, border, active state
- **Border** — width and radius
- **Flag Size** — small, medium, large
- **Name Format** — English name, native name, both, or code only

[Back to top](#table-of-contents)

---

## Settings

**RobArt Metaphrii → Settings**

### General

- **Wrapper function name** — the function the scanner looks for in theme code (default: `ramph_t`, which Metaphrii provides). Use your theme's own helper name if it calls `ramph_t()`
- **Known wrappers** — additional function names to recognise during scanning

### URL Strategy

- **Query string** (default) — appends `?lang=fr_fr` to the current URL
- **Subdirectory** — planned for a future release

### Nav Menu Placement

Configure which WordPress nav menu the switcher is added to. RobArt Metaphrii shows which menu locations your active theme supports.

### Language Persistence

When enabled, the visitor's language choice is saved in a cookie (`ramph_lang`) and restored on their next visit.

[Back to top](#table-of-contents)

---

## Metaphrii Pro

Metaphrii Pro is a separate add-on, sold at [robart-illustration.eu](https://robart-illustration.eu/plugins-wordpress-development/). It adds its own tools to Metaphrii: more switcher styles, JavaScript, plugin, ACF and page-builder scanning (Elementor, Beaver Builder and Gutenberg blocks), AI auto-translation and Custom CSS.

After purchase you receive the Pro package and a licence key by email. Install the package as described in the Pro instructions that come with it. Everything in the free plugin keeps working with or without Pro.

[Back to top](#table-of-contents)

---

## FAQ

**Q: Does removing Metaphrii Pro break the free version?**  
A: No. Free features work independently. Removing Pro simply removes the tools it adds.

**Q: Will translations survive a plugin update?**  
A: Yes. Translations are stored in the database and are not affected by plugin updates.

**Q: Can I translate widget content or menus?**  
A: Yes. The scanner picks up widget text, menu labels, and category, tag and product attribute names and descriptions. Their translations appear on your site alongside post titles, content, excerpts, image alt text and Gutenberg blocks.

**Q: Why does my switcher show a bullet point?**  
A: This is caused by theme CSS bleeding into the switcher. RobArt Metaphrii includes `!important` resets for this, but some themes may override them. Add targeted overrides in **Appearance → Customize → Additional CSS** or your theme's stylesheet.

**Q: How do I report a bug?**  
A: Contact support at [robart-illustration.eu/plugins-wordpress-development/](https://robart-illustration.eu/plugins-wordpress-development/)

[Back to top](#table-of-contents)

---

*RobArt Metaphrii — © 2026 Rob Snow / Rob Art | Illustration*

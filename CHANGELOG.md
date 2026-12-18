# Changelog

All notable changes to **cs-osmembership-plan-styles** are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/), and this project uses [Semantic Versioning](https://semver.org/).

## 🚀 Version 0.2.0 (December 18, 2026)

### 🚀 New
- **Styling tab.** Quick options for the highlighted links: text colour, background colour, underline, italic, padding and rounded corners. Every option is empty by default, so the template's own look stays until you set one. "Inject Default Stylesheet" is now "Make Links Bold" on this tab (same setting, still on by default).
- **Support tab with a message form.** Send a bug report, question or idea to support from the plugin's settings. Site details (site address, plugin, OS Membership, Joomla and PHP versions, number of highlighted plans) go along and are listed on the screen. If the site's mail fails, the text is shown so you can copy it. Support email, support page and support name are settings, and "contact support" messages use them.
- **File check.** The Plugin tab shows whether every file of the plugin installed completely (Joomla doesn't roll back a failed update).
- **17 languages.** Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Spanish, Swedish, Turkish and Chinese (Simplified) join English.
- **Changelog button.** Joomla's Changelog buttons (Extensions and Update screens) and mySites.guru now show this plugin's release notes.

### 🔧 Improvements
- The stylesheet and the Custom CSS now load through Joomla's Web Asset Manager: the plugin's own stylesheet first, then your options and Custom CSS, so they always win. Before, a `<style>` block was pushed into the page by text replacement, and `media/css/plugin.css` was never loaded.
- Custom CSS now applies even with "Make Links Bold" off. Before, turning off the default stylesheet also dropped the Custom CSS.
- The Custom CSS help explains how to give dark mode its own look.
- A CSS class that starts with a digit (not a valid selector) falls back to the default class.
- The Make Links Bold switch is now a green Yes / red No button, like the other Cybersalt plugins.

### 🐛 Fixes
- Installing from the command line (`php cli/joomla.php extension:install`) no longer fails when Debug System is on. The install message is shown only in the administrator.

### 🔍 Security
- Custom CSS is made safe by escaping `<` where it is printed, the Joomla-Brain standard, instead of removing two patterns.

### 📦 Build
- `build.ps1` builds the zip (with `integrity.json`); CI checks PHP syntax on 8.1, 8.3 and 8.4, the manifest, and that every language has every string; Joomla-Brain is a submodule (`.joomla-brain`).

## 🔒 Version 0.1.3 (May 14, 2026)

### 🔒 Security
- **Install-card HTML now passes through Joomla's `InputFilter`** with a strict allowlist of safe inline tags (`<strong>`, `<em>`, `<b>`, `<i>`, `<a>`, `<br>`) and safe attributes (`href`, `target`, `rel`). The previously-deferred v0.1.0 LOW finding is now resolved: a hostile translation INI file can no longer smuggle `<script>`, `<style>`, `javascript:` URIs, or `on*` event handlers into the post-install card. Legitimate formatting (the bold "Open Plugin Settings" button reference, the cybersalt.com / support / GitHub footer links) still renders normally.

## ✨ Version 0.1.2 (May 14, 2026)

### ✨ Improvements
- **Display name spells out "Cybersalt"** — the plugin's name in the Joomla Plugins list, in plugin settings, in the post-install card title, and in the Update Manager's version-available listing now reads *Cybersalt OS Membership Plan Styles* instead of *CS OS Membership Plan Styles*. Folder names, namespaces, and the default CSS class (`cs-osm-premium-member`) are unchanged — they are technical identifiers, not user-facing labels.

## 🐛 Version 0.1.1 (May 14, 2026)

### 🐛 Bug Fixes
- **Field description rendered as actual HTML element** — the "Inject Default Stylesheet" field's description contained a literal `<style>` token in the language string. Joomla's admin form renderer interpreted it as a real `<style>` element, which (a) hid the rest of the description text and (b) broke the surrounding form's Save / Close button click handlers. Replaced with HTML-encoded `&lt;style&gt;` so it renders as text.

### 🔧 Improvements
- **SQL field query simplified** — switched the Highlighted Plans picker query from aliased-column form (`SELECT id AS value, title AS text`) to the canonical Joomla-standard form (`SELECT id, title` with `key_field="id"` / `value_field="title"`) used by every other Cybersalt SQL-field picker. Reduces the chance of any layout-specific column-name assumptions tripping up the fancy-select renderer.

## 🚀 Version 0.1.0 (May 14, 2026)

### 📦 New Features
- **Initial release** — Joomla 5 / 6 system plugin that highlights OS Membership directory entries for members on selected plans.
- **Plan picker** — Multi-select of published OS Membership plans, sourced live from `#__osmembership_plans`.
- **Configurable CSS class** — Default `cs-osm-premium-member`; sanitised to a safe CSS identifier before injection.
- **Default stylesheet injection** — Inline `<style>` block emits a `font-weight: 700` rule for the chosen class; toggle off if the template handles styling.
- **Custom CSS textarea** — Free-form CSS appended to the injected stylesheet for site-specific tweaks.
- **`onAfterRender` event subscription** — Plugin runs after Joomla has built the full HTML response, so it works regardless of which OS Membership view rendered the directory page.
- **Update server** — Manifest points at `update.xml` in the GitHub repo so Joomla's Update Manager can detect new releases.
- **Post-install card** — Cybersalt-branded card with light/dark Atum theme switching and direct links to plugin settings + plugins list.
- **Database error tolerance** — If OS Membership isn't installed (table missing), the plugin fails closed instead of throwing.

### 🔍 Security
- All DB queries use prepared statements with `ParameterType::INTEGER` bindings.
- CSS class identifier sanitised to `[A-Za-z0-9_-]+` before interpolation.
- Member IDs typed and re-cast to int before being interpolated into the regex.
- Frontend-only execution (`isClient('site')` guard).
- No file writes, no external HTTP, no exec, no eval.

### 📝 Documentation
- README with installation, configuration, custom-CSS examples, auto-update workflow, and security notes.
- HTML changelog kept in sync with `CHANGELOG.md`.

---

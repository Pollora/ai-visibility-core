# Changelog

## [0.1.0]

First release: the non-administration half of the AI Visibility plugin, as a library.

- `llms.txt` and `llms-full.txt` following llmstxt.org, Markdown twins of posts (`/post.md`, `?format=md`), AI crawler directives in `robots.txt`, `ai.txt` and `identity.json` discovery files, and the Abilities API entries, none of it assuming where WordPress or its content directory lives.
- `Configuration` carries the names the library stores things under (settings option, upload directory, cron hook, bookkeeping options, Markdown cache prefix). `Configuration::legacy()` gives the names the AI Visibility plugin has always used, so the settings, schedule and generated files of an existing site carry over.
- `Settings` reads, normalises and stores the settings; a corrupt row degrades to defaults.
- `AiVisibility::register()` wires everything except an administration screen, and offers `regenerate()`, `generate()`, `lastGenerated()`, `requestRewriteFlush()` and the settings, upload location and file store to a host.
- The public filters (`ai_visibility_llms_txt`, `ai_visibility_markdown_meta`, ...) and the `ai_visibility_file` and `ai_visibility_discovery` query variables keep their names.
- Translations in German, Spanish, French, Italian, Dutch and Brazilian Portuguese.
- Version arbitration between several copies of the package on one site (`bootstrap.php`).

# Security policy

## Supported versions

The latest minor release receives security fixes. Older ones do not.

## Reporting a vulnerability

**Please do not open a public issue.** Use GitHub's private reporting — Security → Report a vulnerability — on this repository.

Useful in a report: the package version, the WordPress and PHP versions, what an attacker gains, and the smallest request that demonstrates it. You can expect an acknowledgement within three working days and an assessment within ten.

## Threat model

This library publishes a description of a site to the public: it is meant to be read by anyone, so **anything it publishes that the site did not already publish is a vulnerability.** In scope:

- **Disclosure of private content**: a password-protected post, a draft, a private or noindex post, or any post that is not public, appearing in `llms.txt`, `llms-full.txt`, a Markdown twin or an ability, or a Markdown response cached for one visitor and served to another.
- **Path escape**: a generated file written, read or deleted outside its own folder of the uploads directory, whatever the configuration.
- **Header or body injection**: a post title, a slug or a filter value that splits a response header or breaks out of the document it is published in.
- **Capability bypass**: an ability that regenerates files or reads settings without the capability it declares.
- **Denial of service** by a request that makes the site generate the large files on every hit instead of reading them from the store.

Out of scope: what a site owner publishes on purpose (a post type listed in the settings, a filter that adds metadata), and what a theme or plugin does inside the filters this library offers.

## What the code does about it

- Only published posts without a password are listed; a post marked noindex by The SEO Framework, Yoast SEO, Rank Math or SEOPress is left out, and its Markdown twin answers 404.
- A password-protected post has no Markdown twin and never reaches the shared Markdown cache.
- The upload folder name is validated: one folder name, no slash, no `..`.
- Files are written to a temporary name and moved into place, so a reader never sees a half-written file; a failed write is reported, never swallowed.
- Generated files are served from the store, and generated once when missing.
- A third-party filter that returns the wrong type is ignored: the unfiltered value is used.
- Abilities declare a capability: `read` to look, `manage_options` to regenerate.
- No outbound request is ever made: the library describes the site, it does not call home.

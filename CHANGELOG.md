# Changelog

## 0.2.0 — 2026-12-10

- Support native DokuWiki headings inside folded bodies, with local section boundaries that preserve surrounding page sections.
- Preserve heading anchors, table-of-contents entries, and fragment navigation into collapsed content.
- Bound inner section edits before the closing fold delimiter and preserve complete folded blocks in surrounding section edits; respect Wrap's existing edit-button suppression.
- Preserve the newline after the opener so a heading or Extab4 table can start immediately on the next line.
- Add parser, source-edit round-trip, TOC fragment, and Wrap/Extab4 compatibility regressions to CI.

## 0.1.2 — 2026-11-18

- Prepare public Extension Manager URL/upload installation and a DokuWiki plugin-directory page.
- Declare PHP 8.2 minimum and advance the date used for update detection.
- Exclude development/publication files from distribution archives.
- Test installation and update using DokuWiki's native Extension Manager archive installer before running parser checks.

## 0.1.1 — 2026-11-17

- Recognize `++==` sections inside paragraph-bearing plugin containers, including Wrap's `<div indent>` and `<WRAP>` blocks.
- Prevent the original folded plugin from consuming the new delimiters in those containers.
- Add the reported indented comparison as a regression fixture and test with both folded and Wrap enabled.

## 0.1.0 — 2026-11-17

- Introduce `++== Label |` / `++==` delimiters.
- Place labels inline and expandable block content beneath their paragraph.
- Support bold and italic labels, including nested combinations.
- Add folded-style dotted borders and disclosure triangles.
- Add keyboard controls, expanded-state announcements, printing, and a no-JavaScript fallback.

# Syntax Tidy (DokuWiki plugin)

DokuWiki "Mort" tightened some of its syntax so that Markdown can be supported. Most pages
are unaffected, but some older markup no longer renders as intended. This admin plugin
finds it, shows a diff of every proposed change, and saves only the pages you tick.

**Admin → Syntax Tidy**

## Fixes

| Fix | Before | After | Default |
|---|---|---|---|
| Spaces inside formatting | `** Not required **` | `**Not required**` (also `__ __`, `// //`, `'' ''`, `<sub>`, `<sup>`, `<del>`) | on |
| Keep the gap next to the word | `//dodgy //text` | `//dodgy// text` instead of `//dodgy//text`: a removed space that separated the text from the next word moves outside the marker (not before punctuation). Works with the fix above; recommended | off |
| Lines with only `//` | a `//` spacer line, now shown as literal slashes | a blank line between text, otherwise removed | on |
| Spaces at the end of lines | including tabs and non-breaking spaces | removed | on |
| Indented horizontal rules | ` ----` | `----` | on |
| Lines with only `\\` | a `\\` spacer line (still renders as a line break) | a blank line, otherwise removed | off |

`\\` at the end of a line is never removed: DokuWiki doesn't turn a single newline into a
line break, so the lines would run together.

Nothing inside `<code>`, `<file>`, `<nowiki>`, `<html>`, `%%…%%` or fenced ``` blocks,
inline code or URLs is changed.

## Listed for a manual look (never changed)

* bold/italic/underline left open at the end of a paragraph (formatting can't run across a blank line any more)
* a heading after other text on the same line
* a line ending in ` //` (a spacer, or the end of some italics?)

## Undo

**Undo a run** lists pages whose latest edit summary starts with a given text (by default
`Tidy`, which this plugin's own summary starts with) and puts the ticked ones back to the
revision before that edit. Pages edited again since are left out.

## Large wikis

Scans run in batches: **Show at most** (default 50) pages that need fixing are listed at a time, and each batch also stops after about 20 seconds. Save the batch, then scan again or click **Continue with the next pages**. Undo works in the same batches.

## Notes

* Pages are saved as minor edits under your name; no subscription mails are sent.
* Pages being edited (locked) are skipped.
* The search index isn't updated directly; DokuWiki re-indexes changed pages itself.
* `wiki:syntax` is skipped by default; it shows this markup on purpose.

License: GPL 2

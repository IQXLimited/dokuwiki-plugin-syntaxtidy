<?php

namespace dokuwiki\plugin\syntaxtidy\src;

/**
 * Tidies one page's raw wiki text for the stricter syntax rules of DokuWiki "Mort".
 *
 * Every fix only touches text outside code: nothing inside <code>, <file>, <nowiki>, <html>,
 * %%...%% or ``` blocks, inline ''monospace''/`code` (except the monospace delimiters themselves)
 * or URLs is changed. Things that can't be fixed safely are reported for a manual look.
 *
 * @license GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */
class Tidy
{
    /** fix => on by default */
    public const FIXES = [
        'formatting'       => true,   // ** bold ** => **bold** (also __ // '' <sub> <sup> <del>)
        'word_gaps'        => false,  // with formatting: keep a removed space as a gap outside the delimiter
        'spacer_slash'     => true,   // lines with nothing but //
        'trailing_spaces'  => true,   // spaces, tabs and non-breaking spaces at line ends
        'hr'               => true,   // " ----" => "----"
        'spacer_backslash' => false,  // lines with nothing but \\ (these still render as a line break)
    ];

    /** @var array<string,bool> */
    protected $fixes;

    /** @var array<string,int> */
    protected $count;

    /** @var string[] */
    protected $review;

    /**
     * @param string[] $fixes the fixes to apply (keys of FIXES); null for the defaults
     */
    public function __construct(?array $fixes = null)
    {
        $this->fixes = [];
        foreach (self::FIXES as $fix => $default) {
            $this->fixes[$fix] = $fixes === null ? $default : in_array($fix, $fixes, true);
        }
    }

    /**
     * Tidy a page.
     *
     * @return array{text:string,count:array<string,int>,review:string[]}
     */
    public function page(string $text): array
    {
        $this->count = array_fill_keys(array_keys(self::FIXES), 0);
        $this->review = [];
        $lines = preg_split('/\r?\n/', $text);
        $out = [];
        $block = null;          // closing marker of the protected block we're in
        $justRemoved = false;   // the previous line was a spacer we removed
        $open = [];             // formatting still open in this paragraph: delimiter => line

        $endParagraph = function () use (&$open) {
            foreach ($open as $d => $at) $this->note($at, "$d is never closed in its paragraph (formatting can no longer run across a blank line)");
            $open = [];
        };

        foreach ($lines as $n => $line) {
            $no = $n + 1;

            // inside a protected block: copy as-is until it closes
            if ($block !== null) {
                $out[] = $line;
                if ($block === '```' ? preg_match('/^\s*(```|~~~)/', $line) : stripos($line, $block) !== false) $block = null;
                continue;
            }
            // a protected block opening on this line (and not closing on it)
            if (preg_match('/^\s*(```|~~~)/', $line)) {
                $block = '```';
            } elseif (preg_match('/<(code|file|nowiki|html)\b[^>]*>/i', $line, $m) && !preg_match('/<\/' . $m[1] . '>/i', $line)) {
                $block = '</' . strtolower($m[1]) . '>';
            } elseif (substr_count($line, '%%') % 2 === 1) {
                $block = '%%';
            }
            if ($block !== null) {
                $endParagraph();
                $out[] = $line;
                $justRemoved = false;
                continue;
            }

            if ($this->fixes['trailing_spaces']) {
                $trimmed = preg_replace('/[ \t\x{00A0}\x{2007}\x{202F}]+$/u', '', $line);
                if ($trimmed !== $line) {
                    $this->count['trailing_spaces']++;
                    $line = $trimmed;
                }
            }

            // spacer lines: between two lines of text they become a blank line (so the
            // text stays apart); otherwise they go, without leaving a double blank line
            if (preg_match('/^\s*(\/\/|\\\\\\\\)\s*$/', $line, $m)) {
                $fix = $m[1] === '//' ? 'spacer_slash' : 'spacer_backslash';
                if ($this->fixes[$fix]) {
                    $this->count[$fix]++;
                    $justRemoved = true;
                    $endParagraph();
                    if ($out && trim(end($out)) !== '') $out[] = '';
                    continue;
                }
            }
            if ($justRemoved && trim($line) === '' && $out && trim(end($out)) === '') continue;
            $justRemoved = false;
            if (trim($line) === '') {
                $endParagraph();
                $out[] = $line;
                continue;
            }

            // a horizontal rule must be a bare line now (two spaces in front would be a code block)
            if ($this->fixes['hr'] && preg_match('/^ (-{4,})\s*$/', $line, $m)) {
                $line = $m[1];
                $this->count['hr']++;
            }

            if ($this->fixes['formatting']) $line = $this->fixFormatting($line);

            // for a manual look
            $isTable = preg_match('/^\s*[|^]/', $line);
            if (preg_match('/\s\/\/\s*$/', $line) && !preg_match('/[a-z]+:\/\/\S*\s*$/i', $line)) {
                $this->note($no, 'ends in " //" (a spacer, or the end of some italics?)', $line);
            }
            if (!$isTable && preg_match('/\S.*?\s={2,}[^=]+={2,}\s*$/', $line)) {
                $this->note($no, 'has a heading after other text (headings must be on their own line now)', $line);
            }
            foreach ($this->unbalanced($line) as $d) {
                if (isset($open[$d])) unset($open[$d]); else $open[$d] = $no;
            }
            $out[] = $line;
        }
        $endParagraph();

        return ['text' => implode("\n", $out), 'count' => array_filter($this->count), 'review' => array_values(array_unique($this->review))];
    }

    protected function note(int $line, string $what, string $text = ''): void
    {
        if ($text !== '' && mb_strlen($text) > 80) $text = mb_substr($text, 0, 80) . '…';
        $this->review[] = "line $line $what" . ($text !== '' ? ": $text" : '');
    }

    /**
     * The line split into [text, protected, text, ...]: inline code, %%...%% and URLs are protected.
     *
     * @return string[]
     */
    protected function split(string $line): array
    {
        return preg_split("/(''.*?''|`[^`]*`|%%.*?%%|[a-z][a-z0-9+.-]*:\\/\\/[^\\s|\\]]*)/i", $line, -1, PREG_SPLIT_DELIM_CAPTURE);
    }

    /**
     * Remove spaces just inside formatting delimiters, which stop them working now.
     *
     * With the word_gaps option, a space that separated the formatted text from the next or
     * previous word is moved outside the delimiter, so "my //dodgy //text" becomes
     * "my //dodgy// text", not "my //dodgy//text" (but not before punctuation: "**x **," becomes "**x**,").
     */
    protected function fixFormatting(string $line): string
    {
        $ws = '[ \t\x{00A0}]';
        // $before/$after: the characters next to the whole match ('' at the start/end of the text)
        $trim = function (string $open, string $inner, string $close, string $whole, string $before, string $after) use ($ws): string {
            $t = preg_replace("/^$ws+|$ws+\$/u", '', $inner);
            if ($t === '' || $t === $inner) return $whole;
            $this->count['formatting']++;
            if (!$this->fixes['word_gaps']) return $open . $t . $close;
            $lead = preg_match("/^$ws/u", $inner) && $before !== '' && !preg_match("/^$ws/u", $before) ? ' ' : '';
            $tail = preg_match("/$ws\$/u", $inner) && $after !== '' && !preg_match("/^$ws|^[.,;:!?)\\]]/u", $after) ? ' ' : '';
            if ($lead !== '' || $tail !== '') $this->count['word_gaps']++;
            return $lead . $open . $t . $close . $tail;
        };
        // run $re over $text, giving the callback the characters on either side of each match
        $around = static function (string $re, string $text, callable $fn): string {
            return preg_replace_callback($re, static function ($m) use ($text, $fn) {
                $start = $m[0][1];
                $end = $start + strlen($m[0][0]);
                $before = $start > 0 ? (preg_match('/.$/su', substr($text, 0, $start), $b) ? $b[0] : '') : '';
                $after = $end < strlen($text) ? (preg_match('/^./su', substr($text, $end), $a) ? $a[0] : '') : '';
                return $fn(array_column($m, 0), $before, $after);
            }, $text, -1, $count, PREG_OFFSET_CAPTURE);
        };
        $parts = $this->split($line);
        foreach ($parts as $i => $part) {
            if ($i % 2) {
                // ''monospace'' itself
                if (preg_match("/^''(.+)''\$/su", $part, $m)) {
                    $parts[$i] = $trim("''", $m[1], "''", $part, $i > 0 ? mb_substr($parts[$i - 1], -1) : '',
                        mb_substr($parts[$i + 1] ?? '', 0, 1));
                }
                continue;
            }
            foreach (['**' => '\*\*', '__' => '__', '//' => '\/\/'] as $d => $re) {
                $part = $around("/$re(.+?)$re/u", $part,
                    static fn($m, $b, $a) => $trim($d, $m[1], $d, $m[0], $b, $a));
            }
            $parts[$i] = $around('/<(sub|sup|del)>(.+?)<\/\1>/u', $part,
                static fn($m, $b, $a) => $trim("<$m[1]>", $m[2], "</$m[1]>", $m[0], $b, $a));
        }
        return implode('', $parts);
    }

    /**
     * Delimiters that appear an odd number of times on the line (outside code and URLs).
     *
     * @return string[]
     */
    protected function unbalanced(string $line): array
    {
        $text = '';
        foreach ($this->split($line) as $i => $part) if (!($i % 2)) $text .= $part;
        // a list bullet "  * " isn't bold
        $text = preg_replace('/^\s+[*-]\s/', '', $text);
        // a trailing " //" is reported on its own
        $text = preg_replace('/\s\/\/\s*$/', '', $text);
        $odd = [];
        foreach (['**', '__', '//'] as $d) {
            if (substr_count($text, $d) % 2) $odd[] = $d;
        }
        return $odd;
    }
}

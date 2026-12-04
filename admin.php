<?php

use dokuwiki\Extension\AdminPlugin;
use dokuwiki\ChangeLog\PageChangeLog;
use dokuwiki\File\PageFile;
use dokuwiki\plugin\syntaxtidy\src\Tidy;

/**
 * Admin page: scan the wiki for markup the stricter "Mort" syntax renders differently,
 * show the fixes as diffs, and save the pages you tick.
 *
 * @license GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */
class admin_plugin_syntaxtidy extends AdminPlugin
{
    /** Seconds one request may spend scanning or saving before it stops and offers to carry on */
    protected const TIME_BUDGET = 20;

    /** Default for "show at most N pages to fix" */
    protected const DEFAULT_LIMIT = 50;

    /** At most this many pages listed under "to look at by hand" per batch */
    protected const MAX_LOOK_AT = 100;

    /** @var array{saved:string[],skipped:array<string,string>,left:int}|null */
    protected $applied;

    /** @var float when this request started */
    protected $started;

    public function __construct()
    {
        $this->started = microtime(true);
    }

    /** Has this request used up its time? */
    protected function outOfTime(): bool
    {
        return microtime(true) - $this->started > self::TIME_BUDGET;
    }

    /** @inheritdoc */
    public function forAdminOnly()
    {
        return true;
    }

    /** @inheritdoc */
    public function getMenuSort()
    {
        return 600;
    }

    /** @inheritdoc */
    public function handle()
    {
        global $INPUT;
        if ($INPUT->post->bool('undo') && checkSecurityToken()) {
            $this->undo(array_map('strval', $INPUT->post->arr('pages')), $INPUT->post->str('prefix'));
            return;
        }
        if (!$INPUT->post->bool('apply') || !checkSecurityToken()) return;

        $tidy = new Tidy($this->selectedFixes());
        $saved = [];
        $skipped = [];
        $pages = array_values(array_unique(array_map('strval', $INPUT->post->arr('pages'))));
        $left = 0;
        foreach ($pages as $i => $id) {
            if ($i > 0 && $this->outOfTime()) {
                $left = count($pages) - $i;
                break;
            }
            $id = cleanID($id);
            if ($id === '' || !page_exists($id)) continue;
            if ($who = checklock($id)) {
                $skipped[$id] = sprintf($this->getLang('locked_by'), $who);
                continue;
            }
            $old = rawWiki($id);
            $new = $tidy->page($old)['text'];
            if ($new === $old) continue;   // changed since the scan, or nothing to do
            // DokuWiki's own indexer picks up the change (indexing here clashes with it on big wikis)
            (new PageFile($id))->saveWikiText($new, $this->getLang('summary'), true);
            $saved[] = $id;
        }
        $this->applied = ['saved' => $saved, 'skipped' => $skipped, 'left' => $left];
        msg(sprintf($this->getLang('saved'), count($saved)), $saved ? 1 : 0);
        if ($left) msg(sprintf($this->getLang('time_left_apply'), $left), 2);
        foreach ($skipped as $id => $why) msg(hsc("$id: $why"), 2);
    }

    /** @inheritdoc */
    public function html()
    {
        global $INPUT;
        echo '<div class="plugin_syntaxtidy">';
        echo '<h1>' . hsc($this->getLang('menu')) . '</h1>';
        echo $this->locale_xhtml('intro');

        echo '<p class="syntaxtidy-modes"><a href="' . wl('', ['do' => 'admin', 'page' => 'syntaxtidy']) . '"'
            . ($INPUT->bool('undo') ? '' : ' class="on"') . '>' . hsc($this->getLang('mode_tidy')) . '</a> '
            . '<a href="' . wl('', ['do' => 'admin', 'page' => 'syntaxtidy', 'undo' => 1]) . '"'
            . ($INPUT->bool('undo') ? ' class="on"' : '') . '>' . hsc($this->getLang('mode_undo')) . '</a></p>';
        if ($INPUT->bool('undo')) {
            $this->undoPage();
            echo '</div>';
            return;
        }

        $fixes = $this->selectedFixes();
        $ns = cleanID($INPUT->str('ns'));
        $exclude = $INPUT->has('exclude') ? $INPUT->str('exclude') : 'wiki:syntax';
        $limit = $INPUT->has('limit') ? max(0, $INPUT->int('limit')) : self::DEFAULT_LIMIT;
        $this->form($fixes, $ns, $exclude, $limit);

        if ($INPUT->bool('scan') || $this->applied !== null) {
            $this->results($fixes, $ns, $exclude, $limit, max(0, $INPUT->int('from')));
        }
        echo '</div>';
    }

    /**
     * The fixes ticked on the form (the defaults before the first scan).
     *
     * @return string[]
     */
    protected function selectedFixes(): array
    {
        global $INPUT;
        if (!$INPUT->has('fix') && !$INPUT->bool('scan') && !$INPUT->post->bool('apply')) {
            return array_keys(array_filter(Tidy::FIXES));
        }
        return array_values(array_intersect(array_keys(Tidy::FIXES), array_map('strval', $INPUT->arr('fix'))));
    }

    protected function form(array $fixes, string $ns, string $exclude, int $limit): void
    {
        echo '<form method="get" action="' . DOKU_SCRIPT . '" class="syntaxtidy-form">'
            . '<input type="hidden" name="do" value="admin"><input type="hidden" name="page" value="syntaxtidy">'
            . '<input type="hidden" name="scan" value="1">';
        echo '<fieldset><legend>' . hsc($this->getLang('fixes')) . '</legend>';
        foreach (array_keys(Tidy::FIXES) as $fix) {
            echo '<label class="syntaxtidy-fix"><input type="checkbox" name="fix[]" value="' . $fix . '"'
                . (in_array($fix, $fixes, true) ? ' checked' : '') . '> <b>' . hsc($this->getLang('fix_' . $fix)) . '</b>'
                . '<small>' . hsc($this->getLang('fix_' . $fix . '_hint')) . '</small></label>';
        }
        echo '</fieldset>';
        echo '<div class="syntaxtidy-where"><label>' . hsc($this->getLang('ns')) . ' <input type="text" name="ns" value="' . hsc($ns)
            . '" placeholder="' . hsc($this->getLang('ns_all')) . '"></label>'
            . '<label>' . hsc($this->getLang('exclude')) . ' <input type="text" name="exclude" value="' . hsc($exclude) . '"></label>'
            . '<label>' . hsc($this->getLang('limit')) . ' <input type="number" name="limit" min="0" value="' . $limit
            . '" class="syntaxtidy-limit"></label>'
            . '<button type="submit" class="button">' . hsc($this->getLang('scan')) . '</button></div>'
            . '<p class="syntaxtidy-hint">' . hsc($this->getLang('limit_hint')) . '</p>';
        echo '</form>';
    }

    /**
     * Scan the pages and show what would change.
     */
    protected function results(array $fixes, string $ns, string $exclude, int $limit, int $from): void
    {
        global $conf;
        $tidy = new Tidy($fixes);

        $skip = array_filter(array_map('cleanID', preg_split('/[\s,]+/', $exclude)));
        $data = [];
        $dir = $conf['datadir'] . ($ns !== '' ? '/' . utf8_encodeFN(str_replace(':', '/', $ns)) : '');
        search($data, $dir, 'search_allpages', ['skipacl' => true]);
        $total = count($data);

        // scan from $from until the batch is full or the time is up, then offer to carry on
        $changes = [];
        $lookAt = [];
        $moreLookAt = 0;
        $scanned = 0;
        $next = null;
        for ($i = $from; $i < $total; $i++) {
            if ($i > $from && (($limit && count($changes) >= $limit) || $this->outOfTime())) {
                $next = $i;
                break;
            }
            $id = ($ns !== '' ? "$ns:" : '') . $data[$i]['id'];
            if ($this->excluded($id, $skip)) continue;
            $scanned++;
            $old = rawWiki($id);
            if ($old === '') continue;
            $res = $tidy->page($old);
            if ($res['text'] !== $old) {
                $changes[$id] = $res + ['old' => $old];
            } elseif ($res['review']) {
                if (count($lookAt) < self::MAX_LOOK_AT) $lookAt[$id] = $res['review']; else $moreLookAt++;
            }
        }
        $params = ['do' => 'admin', 'page' => 'syntaxtidy', 'scan' => 1, 'ns' => $ns, 'exclude' => $exclude, 'limit' => $limit, 'fix' => $fixes];

        echo '<h2>' . hsc($this->getLang('results')) . '</h2>';
        echo '<p>' . sprintf(hsc($this->getLang('summary_line')), $scanned, count($changes), count($lookAt) + $moreLookAt) . ' '
            . sprintf(hsc($this->getLang('progress')), min($total, $from + 1), $next ?? $total, $total) . '</p>';
        if ($next !== null) {
            echo '<p class="syntaxtidy-next">' . hsc($this->getLang($this->outOfTime() ? 'stopped_time' : 'stopped_limit')) . ' '
                . '<a class="button" href="' . wl('', $params + ['from' => $next]) . '">' . hsc($this->getLang('continue')) . '</a></p>';
        }
        if ($this->applied && $this->applied['saved']) {
            echo '<div class="syntaxtidy-done">' . sprintf(hsc($this->getLang('saved')), count($this->applied['saved'])) . ' '
                . implode(', ', array_map(static fn($id) => '<a href="' . wl($id) . '">' . hsc($id) . '</a>', $this->applied['saved'])) . '</div>';
        }

        if ($changes) {
            // after saving, scan again from the start of this batch: saved pages drop out, the rest move up
            echo '<form method="post" action="' . wl('', array_diff_key($params, ['fix' => 1]) + ['from' => $from], false, '&')
                . '" class="syntaxtidy-apply" data-syntaxtidy>';
            formSecurityToken();
            echo '<input type="hidden" name="apply" value="1">';
            foreach ($fixes as $f) echo '<input type="hidden" name="fix[]" value="' . hsc($f) . '">';
            echo '<p class="syntaxtidy-bar"><label><input type="checkbox" data-syntaxtidy-all checked> ' . hsc($this->getLang('select_all'))
                . '</label> <button type="submit" class="button">' . hsc($this->getLang('apply')) . '</button></p>';
            foreach ($changes as $id => $res) {
                echo '<div class="syntaxtidy-page"><label class="syntaxtidy-pagehead"><input type="checkbox" name="pages[]" value="' . hsc($id) . '" checked> '
                    . '<a href="' . wl($id) . '" target="_blank">' . hsc($id) . '</a></label> <span class="syntaxtidy-counts">'
                    . hsc($this->counts($res['count'])) . '</span>';
                $this->reviewList($res['review']);
                echo '<details><summary>' . hsc($this->getLang('show_diff')) . '</summary>' . $this->diff($res['old'], $res['text']) . '</details></div>';
            }
            echo '<p class="syntaxtidy-bar"><button type="submit" class="button">' . hsc($this->getLang('apply')) . '</button></p>';
            echo '</form>';
        } else {
            echo '<p><b>' . hsc($this->getLang('nothing')) . '</b></p>';
        }

        if ($lookAt) {
            echo '<h2>' . hsc($this->getLang('look_at')) . '</h2><p>' . hsc($this->getLang('look_at_intro')) . '</p>';
            if ($moreLookAt) echo '<p>' . sprintf(hsc($this->getLang('look_at_more')), count($lookAt), count($lookAt) + $moreLookAt) . '</p>';
            foreach ($lookAt as $id => $review) {
                echo '<div class="syntaxtidy-page"><a href="' . wl($id) . '" target="_blank">' . hsc($id) . '</a>'
                    . ' <a class="syntaxtidy-edit" href="' . wl($id, ['do' => 'edit']) . '" target="_blank">' . hsc($this->getLang('edit')) . '</a>';
                $this->reviewList($review);
                echo '</div>';
            }
        }
    }

    /**
     * Pages whose latest edit has a summary starting with $prefix, with the revision before it.
     * Looks from position $from in the page list, until $limit are found or the time is up.
     *
     * @return array{found:array<string,array{rev:int,prev:int,info:array}>,next:?int,total:int}
     */
    protected function findTidied(string $prefix, int $limit, int $from): array
    {
        global $conf;
        $data = [];
        search($data, $conf['datadir'], 'search_allpages', ['skipacl' => true]);
        $total = count($data);
        $found = [];
        $next = null;
        for ($i = $from; $i < $total; $i++) {
            if ($i > $from && (($limit && count($found) >= $limit) || $this->outOfTime())) {
                $next = $i;
                break;
            }
            $id = $data[$i]['id'];
            $cl = new PageChangeLog($id);
            $rev = $cl->currentRevision();
            $info = $rev ? $cl->getRevisionInfo($rev) : false;
            if (!$info || strpos((string)$info['sum'], $prefix) !== 0) continue;
            $prev = $cl->getRelativeRevision($rev, -1);
            if (!$prev) continue;
            $found[$id] = ['rev' => (int)$rev, 'prev' => (int)$prev, 'info' => $info];
        }
        return ['found' => $found, 'next' => $next, 'total' => $total];
    }

    /**
     * Undo view: pages last saved by a tidy run, to put back as they were before it.
     */
    protected function undoPage(): void
    {
        global $INPUT;
        $prefix = $INPUT->has('prefix') ? trim($INPUT->str('prefix')) : 'Tidy';
        $limit = $INPUT->has('limit') ? max(0, $INPUT->int('limit')) : self::DEFAULT_LIMIT;
        $from = max(0, $INPUT->int('from'));
        echo '<p>' . hsc($this->getLang('undo_intro')) . '</p>';
        echo '<form method="get" action="' . DOKU_SCRIPT . '" class="syntaxtidy-where">'
            . '<input type="hidden" name="do" value="admin"><input type="hidden" name="page" value="syntaxtidy"><input type="hidden" name="undo" value="1">'
            . '<label>' . hsc($this->getLang('undo_prefix')) . ' <input type="text" name="prefix" value="' . hsc($prefix) . '"></label>'
            . '<label>' . hsc($this->getLang('limit')) . ' <input type="number" name="limit" min="0" value="' . $limit . '" class="syntaxtidy-limit"></label>'
            . '<button type="submit" class="button">' . hsc($this->getLang('undo_find')) . '</button></form>';
        if ($prefix === '') return;

        $res = $this->findTidied($prefix, $limit, $from);
        $found = $res['found'];
        $params = ['do' => 'admin', 'page' => 'syntaxtidy', 'undo' => 1, 'prefix' => $prefix, 'limit' => $limit];
        echo '<p>' . sprintf(hsc($this->getLang('progress')), min($res['total'], $from + 1), $res['next'] ?? $res['total'], $res['total']) . '</p>';
        if ($res['next'] !== null) {
            echo '<p class="syntaxtidy-next">' . hsc($this->getLang($this->outOfTime() ? 'stopped_time' : 'stopped_limit')) . ' '
                . '<a class="button" href="' . wl('', $params + ['from' => $res['next']]) . '">' . hsc($this->getLang('continue')) . '</a></p>';
        }
        if (!$found) {
            echo '<p><b>' . hsc($this->getLang('undo_none')) . '</b></p>';
            return;
        }
        echo '<form method="post" action="' . wl('', $params + ['from' => $from], false, '&') . '" data-syntaxtidy>';
        formSecurityToken();
        echo '<input type="hidden" name="undo" value="1"><input type="hidden" name="prefix" value="' . hsc($prefix) . '">';
        echo '<p class="syntaxtidy-bar"><label><input type="checkbox" data-syntaxtidy-all checked> ' . hsc($this->getLang('select_all'))
            . '</label> <span>' . sprintf(hsc($this->getLang('undo_count')), count($found)) . '</span> '
            . '<button type="submit" class="button">' . hsc($this->getLang('undo_apply')) . '</button></p>';
        foreach ($found as $id => $f) {
            echo '<div class="syntaxtidy-page"><label class="syntaxtidy-pagehead"><input type="checkbox" name="pages[]" value="' . hsc($id) . '" checked> '
                . '<a href="' . wl($id) . '" target="_blank">' . hsc($id) . '</a></label> <span class="syntaxtidy-counts">'
                . hsc(dformat($f['rev']) . ' · ' . $f['info']['sum']) . '</span>'
                . '<details><summary>' . hsc($this->getLang('show_diff')) . '</summary>'
                . $this->diff(rawWiki($id), rawWiki($id, $f['prev'])) . '</details></div>';
        }
        echo '<p class="syntaxtidy-bar"><button type="submit" class="button">' . hsc($this->getLang('undo_apply')) . '</button></p></form>';
    }

    /**
     * Put pages back to the revision before their latest (tidy) edit.
     *
     * @param string[] $pages
     */
    protected function undo(array $pages, string $prefix): void
    {
        if (trim($prefix) === '') return;
        $done = 0;
        $pages = array_values(array_unique(array_map('cleanID', $pages)));
        foreach ($pages as $i => $id) {
            if ($i > 0 && $this->outOfTime()) {
                msg(sprintf($this->getLang('time_left_apply'), count($pages) - $i), 2);
                break;
            }
            if ($id === '' || !page_exists($id)) continue;
            if ($who = checklock($id)) {
                msg(hsc("$id: " . sprintf($this->getLang('locked_by'), $who)), 2);
                continue;
            }
            // re-check: only if the latest edit is still the tidy one
            $cl = new PageChangeLog($id);
            $rev = $cl->currentRevision();
            $info = $rev ? $cl->getRevisionInfo($rev) : false;
            if (!$info || strpos((string)$info['sum'], trim($prefix)) !== 0) continue;
            $prev = $cl->getRelativeRevision($rev, -1);
            if (!$prev) continue;
            $text = rawWiki($id, $prev);
            if ($text === '') continue;   // never blank a page
            (new PageFile($id))->saveWikiText($text, sprintf($this->getLang('undo_summary'), dformat($prev)), true);
            $done++;
        }
        msg(sprintf($this->getLang('undone'), $done), $done ? 1 : 0);
    }

    protected function excluded(string $id, array $skip): bool
    {
        foreach ($skip as $s) {
            if ($id === $s || strpos($id, rtrim($s, ':') . ':') === 0 && substr($s, -1) === ':') return true;
        }
        return false;
    }

    protected function counts(array $count): string
    {
        $parts = [];
        foreach ($count as $fix => $n) $parts[] = sprintf($this->getLang('count_' . $fix), $n);
        return implode(' · ', $parts);
    }

    protected function reviewList(array $review): void
    {
        if (!$review) return;
        echo '<ul class="syntaxtidy-review">';
        foreach ($review as $r) echo '<li>' . hsc($r) . '</li>';
        echo '</ul>';
    }

    protected function diff(string $old, string $new): string
    {
        $diff = (new UnifiedDiffFormatter())->format(new Diff(explode("\n", $old), explode("\n", $new)));
        $html = '';
        foreach (explode("\n", $diff) as $l) {
            $c = $l !== '' ? $l[0] : '';
            $cls = $c === '+' ? 'add' : ($c === '-' ? 'del' : ($c === '@' ? 'hunk' : ''));
            $html .= $cls ? '<span class="' . $cls . '">' . hsc($l) . "</span>\n" : hsc($l) . "\n";
        }
        return '<pre class="syntaxtidy-diff">' . $html . '</pre>';
    }
}

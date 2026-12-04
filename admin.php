<?php

use dokuwiki\Extension\AdminPlugin;
use dokuwiki\ChangeLog\PageChangeLog;
use dokuwiki\File\PageFile;
use dokuwiki\Search\Indexer;
use dokuwiki\plugin\syntaxtidy\src\Tidy;

/**
 * Admin page: scan the wiki for markup the stricter "Mort" syntax renders differently,
 * show the fixes as diffs, and save the pages you tick.
 *
 * @license GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */
class admin_plugin_syntaxtidy extends AdminPlugin
{
    /** @var array{saved:string[],skipped:array<string,string>}|null */
    protected $applied;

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
        @set_time_limit(300);

        $tidy = new Tidy($this->selectedFixes());
        $saved = [];
        $skipped = [];
        foreach (array_unique(array_map('strval', $INPUT->post->arr('pages'))) as $id) {
            $id = cleanID($id);
            if ($id === '' || !page_exists($id)) continue;
            if ($who = checklock($id)) {
                $skipped[$id] = sprintf($this->getLang('locked_by'), $who);
                continue;
            }
            $old = rawWiki($id);
            $new = $tidy->page($old)['text'];
            if ($new === $old) continue;   // changed since the scan, or nothing to do
            (new PageFile($id))->saveWikiText($new, $this->getLang('summary'), true);
            (new Indexer())->addPage($id, true);
            $saved[] = $id;
        }
        $this->applied = ['saved' => $saved, 'skipped' => $skipped];
        msg(sprintf($this->getLang('saved'), count($saved)), $saved ? 1 : 0);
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
        $this->form($fixes, $ns, $exclude);

        if ($INPUT->bool('scan') || $this->applied !== null) $this->results($fixes, $ns, $exclude);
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

    protected function form(array $fixes, string $ns, string $exclude): void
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
            . '<button type="submit" class="button">' . hsc($this->getLang('scan')) . '</button></div>';
        echo '</form>';
    }

    /**
     * Scan the pages and show what would change.
     */
    protected function results(array $fixes, string $ns, string $exclude): void
    {
        global $conf;
        @set_time_limit(300);
        $tidy = new Tidy($fixes);

        $skip = array_filter(array_map('cleanID', preg_split('/[\s,]+/', $exclude)));
        $data = [];
        $dir = $conf['datadir'] . ($ns !== '' ? '/' . utf8_encodeFN(str_replace(':', '/', $ns)) : '');
        search($data, $dir, 'search_allpages', ['skipacl' => true]);

        $changes = [];
        $lookAt = [];
        $scanned = 0;
        foreach ($data as $item) {
            $id = ($ns !== '' ? "$ns:" : '') . $item['id'];
            if ($this->excluded($id, $skip)) continue;
            $scanned++;
            $old = rawWiki($id);
            if ($old === '') continue;
            $res = $tidy->page($old);
            if ($res['text'] !== $old) $changes[$id] = $res + ['old' => $old];
            elseif ($res['review']) $lookAt[$id] = $res['review'];
        }

        echo '<h2>' . hsc($this->getLang('results')) . '</h2>';
        echo '<p>' . sprintf(hsc($this->getLang('summary_line')), $scanned, count($changes), count($lookAt)) . '</p>';
        if ($this->applied && $this->applied['saved']) {
            echo '<div class="syntaxtidy-done">' . sprintf(hsc($this->getLang('saved')), count($this->applied['saved'])) . ' '
                . implode(', ', array_map(static fn($id) => '<a href="' . wl($id) . '">' . hsc($id) . '</a>', $this->applied['saved'])) . '</div>';
        }

        if ($changes) {
            echo '<form method="post" action="' . wl('', ['do' => 'admin', 'page' => 'syntaxtidy', 'scan' => 1, 'ns' => $ns, 'exclude' => $exclude], false, '&')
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
     *
     * @return array<string,array{rev:int,prev:int,info:array}>
     */
    protected function findTidied(string $prefix): array
    {
        global $conf;
        $data = [];
        search($data, $conf['datadir'], 'search_allpages', ['skipacl' => true]);
        $found = [];
        foreach ($data as $item) {
            $id = $item['id'];
            $cl = new PageChangeLog($id);
            $rev = $cl->currentRevision();
            $info = $rev ? $cl->getRevisionInfo($rev) : false;
            if (!$info || strpos((string)$info['sum'], $prefix) !== 0) continue;
            $prev = $cl->getRelativeRevision($rev, -1);
            if (!$prev) continue;
            $found[$id] = ['rev' => (int)$rev, 'prev' => (int)$prev, 'info' => $info];
        }
        return $found;
    }

    /**
     * Undo view: pages last saved by a tidy run, to put back as they were before it.
     */
    protected function undoPage(): void
    {
        global $INPUT;
        @set_time_limit(300);
        $prefix = $INPUT->has('prefix') ? trim($INPUT->str('prefix')) : 'Tidy';
        echo '<p>' . hsc($this->getLang('undo_intro')) . '</p>';
        echo '<form method="get" action="' . DOKU_SCRIPT . '" class="syntaxtidy-where">'
            . '<input type="hidden" name="do" value="admin"><input type="hidden" name="page" value="syntaxtidy"><input type="hidden" name="undo" value="1">'
            . '<label>' . hsc($this->getLang('undo_prefix')) . ' <input type="text" name="prefix" value="' . hsc($prefix) . '"></label>'
            . '<button type="submit" class="button">' . hsc($this->getLang('undo_find')) . '</button></form>';
        if ($prefix === '') return;

        $found = $this->findTidied($prefix);
        if (!$found) {
            echo '<p><b>' . hsc($this->getLang('undo_none')) . '</b></p>';
            return;
        }
        echo '<form method="post" action="' . wl('', ['do' => 'admin', 'page' => 'syntaxtidy', 'undo' => 1, 'prefix' => $prefix], false, '&')
            . '" data-syntaxtidy>';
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
        @set_time_limit(300);
        if (trim($prefix) === '') return;
        $done = 0;
        foreach (array_unique(array_map('cleanID', $pages)) as $id) {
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
            (new Indexer())->addPage($id, true);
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

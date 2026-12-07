<?php
/**
 * English language file for the syntaxtidy plugin
 *
 * @license GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */

$lang['menu']    = 'Syntax Tidy';
$lang['summary'] = 'Tidy markup for the Mort syntax rules (syntaxtidy)';

$lang['mode_tidy'] = 'Find and fix';
$lang['mode_undo'] = 'Undo a run';

$lang['fixes']   = 'Fixes';
$lang['fix_formatting']            = 'Spaces inside formatting';
$lang['fix_formatting_hint']       = '** Not required ** becomes **Not required**. The same for __underline__, //italic//, \'\'monospace\'\' and <sub>, <sup>, <del>. With spaces just inside the markers they are no longer formatted.';
$lang['fix_word_gaps']             = 'Keep the gap next to the word';
$lang['fix_word_gaps_hint']        = 'With "Spaces inside formatting": a removed space that separated the text from the next word moves outside the marker, so "my //dodgy //text" becomes "my //dodgy// text" instead of running into "dodgytext". Recommended.';
$lang['fix_spacer_slash']          = 'Lines with only //';
$lang['fix_spacer_slash_hint']     = 'Old spacer lines that now show as literal slashes. Between two lines of text one becomes a blank line, otherwise it is removed.';
$lang['fix_trailing_spaces']       = 'Spaces at the end of lines';
$lang['fix_trailing_spaces_hint']  = 'Including tabs and non-breaking spaces pasted from Word or e-mail.';
$lang['fix_hr']                    = 'Indented horizontal rules';
$lang['fix_hr_hint']               = '" ----" becomes "----": a rule must be a bare line now.';
$lang['fix_spacer_backslash']      = 'Lines with only \\\\';
$lang['fix_spacer_backslash_hint'] = 'These still render as a line break, so only tick this if you want them replaced by a blank line. Line breaks at the end of a line are never touched: without them the lines would run together.';

$lang['ns']      = 'Namespace';
$lang['ns_all']  = 'whole wiki';
$lang['exclude'] = 'Skip pages';
$lang['scan']    = 'Scan';
$lang['limit']   = 'Show at most';
$lang['limit_hint'] = 'Pages that need fixing are shown in batches of this many (0 = no limit). Each batch also stops after about 20 seconds, so large wikis work in steps: save a batch, then carry on.';
$lang['progress']       = '(Pages %1$d to %2$d of %3$d.)';
$lang['stopped_limit']  = 'This batch is full.';
$lang['stopped_time']   = 'Stopped after 20 seconds to stay within the server\'s time limit.';
$lang['continue']       = 'Continue with the next pages';
$lang['time_left_apply'] = '%d ticked page(s) were not saved yet (time limit). Scan this batch again and save the rest.';
$lang['look_at_more']   = 'Showing the first %1$d of %2$d.';

$lang['results']      = 'Results';
$lang['summary_line'] = '%1$d pages scanned: %2$d can be fixed, %3$d only have things to look at.';
$lang['nothing']      = 'Nothing to fix.';
$lang['select_all']   = 'All';
$lang['apply']        = 'Save the ticked pages';
$lang['show_diff']    = 'Show changes';
$lang['saved']        = '%d page(s) saved.';
$lang['locked_by']    = 'skipped, being edited by %s';
$lang['look_at']      = 'To look at by hand';
$lang['look_at_intro'] = 'Nothing here is changed automatically. Each needs a person to decide what was meant.';
$lang['edit']         = 'edit';

$lang['count_formatting']       = '%d formatting';
$lang['count_word_gaps']        = '%d gap(s) kept';
$lang['count_spacer_slash']     = '%d // line(s)';
$lang['count_spacer_backslash'] = '%d \\\\ line(s)';
$lang['count_trailing_spaces']  = '%d trailing space(s)';
$lang['count_hr']               = '%d rule(s)';

$lang['undo_intro']   = 'Pages whose latest edit has a summary starting with the text below, so they can be put back as they were just before it. A page edited again since is not listed.';
$lang['undo_prefix']  = 'Edit summary starts with';
$lang['undo_find']    = 'Find';
$lang['undo_none']    = 'No pages found.';
$lang['undo_count']   = '%d page(s)';
$lang['undo_apply']   = 'Put the ticked pages back';
$lang['undo_summary'] = 'Undo syntax tidy (back to the revision of %s)';
$lang['undone']       = '%d page(s) put back.';

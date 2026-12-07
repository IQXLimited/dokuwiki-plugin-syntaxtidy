<?php

namespace dokuwiki\plugin\syntaxtidy\test;

use DokuWikiTest;
use dokuwiki\plugin\syntaxtidy\src\Tidy;

/**
 * @group plugin_syntaxtidy
 * @group plugins
 */
class TidyTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['syntaxtidy'];

    public function testFormatting(): void
    {
        $r = (new Tidy())->page("** Not required ** and __ u __ and // i // and '' m '' and <sub> 2 </sub>\n**ok** //ok// ''ok''");
        $this->assertSame("**Not required** and __u__ and //i// and ''m'' and <sub>2</sub>\n**ok** //ok// ''ok''", $r['text']);
        $this->assertSame(['formatting' => 5], $r['count']);
    }

    public function testSpaceMovedOutside(): void
    {
        $t = "My clumsy //dodgy //following text and **x **, then ** y**z\nstart// a //end ''m ''n";
        $r = (new Tidy(['formatting', 'word_gaps']))->page($t);
        $this->assertSame("My clumsy //dodgy// following text and **x**, then **y**z\nstart //a// end ''m'' n", $r['text']);
        $this->assertSame(['formatting' => 5, 'word_gaps' => 3], array_filter($r['count']));
        // off by default: spaces are just removed
        $r = (new Tidy())->page($t);
        $this->assertSame("My clumsy //dodgy//following text and **x**, then **y**z\nstart//a//end ''m''n", $r['text']);
    }

    public function testUrlsAndCodeUntouched(): void
    {
        $t = "see https://example.com/a// and http://x.y/ // z\n<code>\n** z **\n//\n</code>\n%%** p **%%\n`** q **`";
        $r = (new Tidy())->page($t);
        $this->assertSame($t, $r['text']);
    }

    public function testSpacerLines(): void
    {
        $r = (new Tidy())->page("one\n//\ntwo\n\n//\n\nthree\n\\\\\nfour");
        $this->assertSame("one\n\ntwo\n\nthree\n\\\\\nfour", $r['text'], '\\\\ lines kept by default');
        $r = (new Tidy(['spacer_backslash']))->page("three\n\\\\\nfour");
        $this->assertSame("three\n\nfour", $r['text']);
    }

    public function testTrailingLineBreaksKept(): void
    {
        $t = "**a** one\\\\\n**b** two \\\\\n| a \\\\ b |";
        $this->assertSame($t, (new Tidy())->page($t)['text']);
    }

    public function testTrailingSpacesAndRules(): void
    {
        $r = (new Tidy())->page("a  \nb\t\xc2\xa0\n ----\n  ----\nvoilà");
        $this->assertSame("a\nb\n----\n  ----\nvoilà", $r['text']);
        $this->assertSame(['trailing_spaces' => 2, 'hr' => 1], $r['count']);
    }

    public function testOnlySelectedFixes(): void
    {
        $r = (new Tidy(['hr']))->page("** x **  \n ----");
        $this->assertSame("** x **  \n----", $r['text']);
    }

    public function testReview(): void
    {
        $r = (new Tidy())->page("**open bold\n\nnext\nfoo ====== Bar ======\n  * list item\nends //");
        $this->assertCount(3, $r['review']);
        $this->assertStringContainsString('line 1 ** is never closed', $r['review'][1] . $r['review'][0] . $r['review'][2]);
    }
}

<?php
/** Heading regressions; loaded by integration.php with its real parser helpers. */

function fsEdits($html)
{
    preg_match_all('/<!-- EDIT({.*?}) -->/', $html, $matches);
    return array_map(function ($json) {
        return json_decode(htmlspecialchars_decode($json, ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
    }, $matches[1]);
}

function fsHeadingTree($source)
{
    $html = renderWiki($source);
    $xml = new DOMDocument();
    fsCheck(@$xml->loadXML('<root>' . $html . '</root>'), 'Heading output must be balanced XHTML before browser repair');
    $xp = doc($html);
    fsCheck($xp->query('//p//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5]')->length === 0, 'Headings must not occur inside paragraphs');
    return [$html, $xp];
}

$oldHeadingConf = array_intersect_key($conf, array_flip(['maxseclevel', 'maxtoclevel', 'toptoclevel', 'tocminheads']));
$conf['maxseclevel'] = 5;
$conf['maxtoclevel'] = 5;
$conf['toptoclevel'] = 1;
$conf['tocminheads'] = 1;

$headingSource = "====== Outside before ======\nRésumé before.\n\n++== Details |\n==== Inner heading ====\nFirst body.\n\n=== Inner child ===\nSecond body.\n\n===== Inner shallower =====\nLast body.\n++==\n\nAfter the fold.\n\n===== Outside after =====\nOutside body.";
[$headingHtml, $xp] = fsHeadingTree($headingSource);
$fold = '//div[@class="foldedsection-body"]';
fsCheck($xp->query($fold . '/h3[@id="inner_heading"]')->length === 1, 'First-line body heading must render with its native level and anchor');
fsCheck($xp->query($fold . '/h4[@id="inner_child"]')->length === 1, 'Subheading must render inside the fold');
fsCheck($xp->query($fold . '/h2[@id="inner_shallower"]')->length === 1, 'A shallower heading must not escape the fold');
fsCheck($xp->query($fold . '/div[@class="level3"]/p[contains(.,"First body")]')->length === 1, 'First local heading must own its body');
fsCheck($xp->query($fold . '/div[@class="level4"]/p[contains(.,"Second body")]')->length === 1, 'Local heading sections must be siblings like native sections');
fsCheck($xp->query('//div[@class="level1"]/' . substr($fold, 2))->length === 1, 'Fold must remain inside the outer section');
fsCheck($xp->query('//div[@class="level1"]/p[contains(.,"After the fold")]')->length === 1, 'Text after fold must return to the outer section');
fsCheck($xp->query('//h2[@id="outside_after"]/ancestor::div[@class="foldedsection-body" or @class="level1"]')->length === 0, 'Next outside heading must close the original outer section');
fsCheck(!str_contains($headingHtml, 'plugin_foldedsection_boundary'), 'Edit boundaries must not leak into output');

// The real renderer's TOC must point to exactly one rendered heading per item.
$headingToc = $TOC;
foreach ($headingToc as $item) {
    $anchor = substr($item['link'], 1);
    fsCheck($xp->query('//*[@id="' . $anchor . '"]')->length === 1, 'Every TOC link must resolve to one rendered heading');
}
fsCheck(count($headingToc) === 5, 'TOC must contain both inner and outer headings');

// Exercise the actual editor slicing and button generator against a disposable page.
$editID = 'foldedsection:heading-test-' . bin2hex(random_bytes(8));
$editFile = wikiFN($editID);
io_saveFile($editFile, $headingSource);
try {
    $headingEdits = fsEdits($headingHtml);
    $byName = array_column($headingEdits, null, 'name');
    foreach (['Inner heading', 'Inner child', 'Inner shallower'] as $name) {
        fsCheck(isset($byName[$name]), 'Inner heading must have an edit range: ' . $name);
        $slices = rawWikiSlices($byName[$name]['range'], $editID);
        fsCheck(str_starts_with($slices[1], str_repeat('=', ['Inner heading' => 4, 'Inner child' => 3, 'Inner shallower' => 5][$name]) . ' ' . $name), 'Editor slice must begin at the exact heading byte offset');
        fsCheck(str_contains($slices[1], ['Inner heading' => 'First body.', 'Inner child' => 'Second body.', 'Inner shallower' => 'Last body.'][$name]), 'Editor slice must retain the complete body text');
        fsCheck(!str_contains($slices[1], '++==') && !str_contains($slices[1], 'After the fold'), 'Inner edits must exclude fold delimiters and outside text');
        fsCheck(implode('', $slices) === $headingSource, 'Unchanged edit must round-trip the page source exactly');
        $edited = con($slices[0], $slices[1] . "\nEdited content.\n", $slices[2], true);
        [, $editedXP] = fsHeadingTree($edited);
        fsCheck($editedXP->query($fold . '//p[contains(.,"Edited content")]')->length === 1, 'Saving inner edits must preserve a valid containing fold');
    }
    $outerSlices = rawWikiSlices($byName['Outside before']['range'], $editID);
    fsCheck(substr_count($outerSlices[1], '++==') === 2 && str_contains($outerSlices[1], 'After the fold'), 'Outer edit must retain the complete folded block and following outer text');
    fsCheck(!str_contains($outerSlices[1], 'Outside after'), 'Outer edit must stop at the next outside heading');
    $oldInfo = $INFO;
    $INFO = ['writable' => true, 'rev' => '', 'lastmod' => 0];
    $buttons = doc(html_secedit($headingHtml));
    fsCheck($buttons->query('//div[contains(@class,"editbutton_section")]')->length === 5, 'Native section edit buttons must be generated for all editable headings');
    $INFO = $oldInfo;
} finally {
    unlink($editFile);
}

// Deeper, noneditable headings must not prevent the last editable range closing.
$conf['maxseclevel'] = 2;
$deepTail = "++== Levels |\n===== Editable =====\nEditable body.\n\n=== Deep tail ===\nDeep body.\n++==\n\nOutside tail.";
[$deepHtml] = fsHeadingTree($deepTail);
$deepEdits = fsEdits($deepHtml);
fsCheck(count($deepEdits) === 1 && $deepEdits[0]['name'] === 'Editable', 'A deeper final heading must retain the earlier eligible edit');
[$deepFrom, $deepTo] = explode('-', $deepEdits[0]['range']);
$deepSlice = substr($deepTail, $deepFrom - 1, $deepTo - $deepFrom);
fsCheck(str_contains($deepSlice, 'Deep body.') && !str_contains($deepSlice, '++==') && !str_contains($deepSlice, 'Outside tail'), 'The last editable range must end inside the fold even when the final heading is noneditable');
$conf['maxseclevel'] = 5;

// First-heading folds, repeated titles and repeated parses must not leak state.
$twoFolds = "++== First |\n===== Repeated =====\nFirst.\n++==\n\nBetween.\n\n++== Second |\n===== Repeated =====\nSecond.\n++==\n\nAfter both.";
[$twoHtml, $twoXP] = fsHeadingTree($twoFolds);
fsCheck($twoXP->query($fold . '/h2')->length === 2, 'Multiple folds without an outer heading must each own their heading');
fsCheck($twoXP->query('//h2[@id="repeated"] | //h2[@id="repeated1"]')->length === 2, 'Duplicate heading anchors must remain unique');
fsCheck($twoXP->query('//div[@class="dokuwiki"]/p[contains(.,"After both")]')->length === 1, 'Last local section must close before fold exit at page level');
fsCheck(count(fsEdits($twoHtml)) === 2, 'Folds without an outer edit must not create spurious edit ranges');
fsHeadingTree($twoFolds);
fsHeadingTree("++== No headings |\nPlain text.\n++==");

$protected = renderWiki("++== Protected |\n<code>\n===== Code heading =====\n</code>\n\nText ===== inline =====\n\n===== Real heading =====\nText.\n++==");
fsCheck(doc($protected)->query($fold . '//h2')->length === 1, 'Protected code and inline equals must not become headings');
fsCheck(doc($protected)->query('//pre[contains(.,"Code heading")]')->length === 1, 'Code heading syntax must stay literal');

foreach ([0, 2] as $limit) {
    $conf['maxseclevel'] = $limit;
    [$limitedHtml] = fsHeadingTree($headingSource);
    $names = array_column(fsEdits($limitedHtml), 'name');
    fsCheck(!in_array('Inner heading', $names, true) && !in_array('Inner child', $names, true), 'Section edit level limit must be respected');
    fsCheck(in_array('Inner shallower', $names, true) === ($limit === 2), 'Eligible local edit must end even after deeper headings');
    fsCheck(!str_contains($limitedHtml, 'plugin_foldedsection_boundary'), 'Noneditable headings must not unbalance the edit stack');
}
$conf['maxseclevel'] = 5;

if (is_dir(DOKU_PLUGIN . 'wrap')) {
    foreach (['div', 'WRAP'] as $tag) {
        [$wrapped, $wxp] = fsHeadingTree("====== Outside ======\nBefore.\n\n<$tag indent>\n" . $twoFolds . "\n</$tag>\n\nAfter wrap.\n\n===== Following =====\nEnd.");
        fsCheck($wxp->query('//div[contains(@class,"wrap_indent")]/div[@class="foldedsection-body"]/h2')->length === 2, 'Headings must stay inside folded bodies within ' . $tag);
        fsCheck($wxp->query('//div[@class="level1"]/p[contains(.,"After wrap")]')->length === 1, 'Outer section must survive folded headings inside ' . $tag);
        $wrappedNames = array_column(fsEdits($wrapped), 'name');
        fsCheck(in_array('Outside', $wrappedNames, true) && in_array('Following', $wrappedNames, true), 'Container nesting must preserve outside edit ranges');
        $oldInfo = $INFO;
        $INFO = ['writable' => true, 'rev' => '', 'lastmod' => 0];
        $wrappedButtons = doc(html_secedit($wrapped));
        fsCheck($wrappedButtons->query('//div[contains(@class,"wrap_indent")]//div[contains(@class,"editbutton_section")]')->length === 0, 'Respect Wrap suppression of edit buttons inside its containers');
        fsCheck($wrappedButtons->query('//div[contains(@class,"editbutton_section")]')->length === 2, 'Outside edit buttons must survive Wrap suppression');
        $INFO = $oldInfo;
    }
}
if (is_dir(DOKU_PLUGIN . 'extab4')) {
    [$tableHtml, $txp] = fsHeadingTree("++== Table |\n===== Comparison =====\n\n{|\n! Original\n! Modified\n|-\n| Before\n| After\n|}\n++==");
    fsCheck($txp->query($fold . '/div[@class="level2"]//table')->length === 1, 'Extab4 tables must remain inside the local heading section');
}

if (is_dir(DOKU_PLUGIN . 'extab4')) {
    [, $directTableXP] = fsHeadingTree("++== Table immediately after opener |\n{|\n! Original\n! Modified\n|-\n| Before\n| After\n|}\n++==");
    fsCheck($directTableXP->query($fold . '//table')->length === 1, 'Preserving the opener newline must also allow an immediate Extab4 table');
}

// Export real parser output for the JS fragment-link regression harness.
if (isset($argv[2])) {
    $bodies = [];
    foreach ($twoXP->query($fold) as $body) {
        $headings = [];
        foreach ($twoXP->query('.//h2', $body) as $heading) $headings[] = $heading->getAttribute('id');
        $bodies[] = ['id' => $body->getAttribute('id'), 'headings' => $headings];
    }
    $fixture = ['bodies' => $bodies, 'toc' => []];
    renderWiki($twoFolds);
    foreach ($TOC as $item) $fixture['toc'][] = $item['link'];
    file_put_contents($argv[2], json_encode($fixture, JSON_THROW_ON_ERROR));
}
foreach ($oldHeadingConf as $key => $value) $conf[$key] = $value;

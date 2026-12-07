<?php

use App\Support\Community\Html;

it('keeps the whitelisted formatting', function () {
    $html = '<h2>Τίτλος</h2><h3>Sub</h3><h4>Small</h4><p>Κείμενο <strong>έντονο</strong> <b>b</b> <em>πλάγιο</em> <i>i</i> <u>u</u> <s>s</s><br>νέα γραμμή</p><blockquote><p>Παράθεση</p></blockquote>';

    expect(Html::sanitize($html))->toBe($html);
});

it('keeps nested lists', function () {
    $html = '<ul><li><p>Ένα</p><ul><li>Ένα α</li><li>Ένα β<ol><li>βαθιά</li></ol></li></ul></li><li>Δύο</li></ul><ol><li>1</li></ol>';

    expect(Html::sanitize($html))->toBe($html);
});

it('removes scripts, iframes, styles, forms and images with their content', function () {
    $out = Html::sanitize('<p>ok</p><script>alert(1)</script><style>p{color:red}</style><iframe src="https://evil.test"></iframe>'
        .'<img src="x" onerror="alert(1)"><svg onload="alert(1)"><circle/></svg><form action="/x"><input name="a"></form><object data="x"></object><noscript>n</noscript>');

    expect($out)->toBe('<p>ok</p>');
});

it('strips event handlers, style, class and id attributes', function () {
    $out = Html::sanitize('<p class="lead" id="x" style="color:red" onclick="alert(1)" onmouseover=alert(2)>Hi <strong style="x" onclick="y">there</strong></p>');

    expect($out)->toBe('<p>Hi <strong>there</strong></p>');
});

it('unwraps unknown tags but keeps their text', function () {
    expect(Html::sanitize('<div class="x"><span style="color:red">Γεια</span> <font>σου</font></div><table><tr><td>cell</td></tr></table>'))
        ->toBe('Γεια σουcell');
});

it('drops javascript:, data: and other non-http links', function (string $href) {
    $out = Html::sanitize('<p><a href="'.$href.'" onclick="x">κλικ</a></p>');

    expect($out)->toBe('<p>κλικ</p>')->not->toContain('href');
})->with([
    'javascript:alert(1)',
    'JaVaScRiPt:alert(1)',
    ' javascript:alert(1)',
    'java&#x09;script:alert(1)',
    '&#106;avascript:alert(1)',
    'vbscript:msgbox(1)',
    'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==',
    'ftp://example.com/file',
    '/relative/path',
    '#anchor',
]);

it('keeps http, https and mailto links with their allowed attributes only', function () {
    expect(Html::sanitize('<a href="https://altaroam.com/diadromes/" title="Διαδρομές" class="btn" style="x" data-x="1">Δ</a>'))
        ->toBe('<a href="https://altaroam.com/diadromes/" title="Διαδρομές">Δ</a>')
        ->and(Html::sanitize('<a href="http://example.com">e</a>'))->toBe('<a href="http://example.com">e</a>')
        ->and(Html::sanitize('<a href="mailto:info@altaroam.com">mail</a>'))->toBe('<a href="mailto:info@altaroam.com">mail</a>');
});

it('forces rel="noopener" on target=_blank and drops other targets', function () {
    expect(Html::sanitize('<a href="https://example.com" target="_blank">x</a>'))
        ->toBe('<a href="https://example.com" target="_blank" rel="noopener">x</a>')
        ->and(Html::sanitize('<a href="https://example.com" target="_blank" rel="noreferrer nofollow evil">x</a>'))
        ->toBe('<a href="https://example.com" target="_blank" rel="noopener noreferrer nofollow">x</a>')
        ->and(Html::sanitize('<a href="https://example.com" target="_top">x</a>'))
        ->toBe('<a href="https://example.com">x</a>');
});

it('keeps plain text and its newlines so autop() rendering still works', function () {
    $text = "Πρώτη γραμμή\nδεύτερη & τρίτη\n\nΝέα παράγραφος";

    expect(Html::sanitize($text))->toBe("Πρώτη γραμμή\nδεύτερη &amp; τρίτη\n\nΝέα παράγραφος")
        ->and(Html::render(Html::sanitize($text)))->toContain('<p>Πρώτη γραμμή<br />')
        ->toContain('<p>Νέα παράγραφος</p>');
});

it('escapes text that looks like markup and removes comments', function () {
    expect(Html::sanitize('<p>a &lt;script&gt; b</p><!-- wp:paragraph --><!-- <script>x</script> -->'))->toBe('<p>a &lt;script&gt; b</p>');
});

it('returns null from sanitizeOrNull when nothing readable is left', function () {
    expect(Html::sanitizeOrNull(null))->toBeNull()
        ->and(Html::sanitizeOrNull(''))->toBeNull()
        ->and(Html::sanitizeOrNull('<p></p>'))->toBeNull()
        ->and(Html::sanitizeOrNull('<p>&nbsp;</p><script>x</script>'))->toBeNull()
        ->and(Html::sanitizeOrNull('<p>Γεια</p>'))->toBe('<p>Γεια</p>');
});

<?php

use App\Services\Exports\CsvRenderer;
use App\Services\Exports\XlsxWriter;

/**
 * Désignation, référence et note privée sont saisies librement, puis
 * exportées : un texte qui commence comme une formule doit rester du texte.
 */
test('a csv cell that would run as a formula is forced to text', function () {
    $rows = iterator_to_array(app(CsvRenderer::class)->render(['a', 'b', 'c', 'd', 'e', 'f'], [
        ['=HYPERLINK("http://x","ok")', '+1+1', '@SUM(A1)', '-cmd', '-12,5', 'Hospitalisation'],
    ]), false);

    expect($rows[1])->toBe(["'=HYPERLINK(\"http://x\",\"ok\")", "'+1+1", "'@SUM(A1)", "'-cmd", '-12,5', 'Hospitalisation']);
});

test('an xlsx cell starting with « = » is written as text, never as a formula', function () {
    $path = tempnam(sys_get_temp_dir(), 'xlsx');

    app(XlsxWriter::class)->write($path, 'Test', ['designation', 'montant'], [['=1+1', 500_000]]);

    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    expect($sheet)->not->toContain('<f>')
        ->and($sheet)->toContain('=1+1')
        ->and($sheet)->toContain('500000');
});

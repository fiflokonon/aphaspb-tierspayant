<?php

use Illuminate\Support\Facades\File;

/**
 * Lit le template sans ses commentaires HTML : la revue du design du 05/10/2026
 * avait mis en commentaire le nom de l'officine et le montage de la puce dans le
 * bandeau supérieur. Le nom n'apparaissait plus nulle part dans l'espace
 * officine, sans qu'aucun outil ne le signale.
 *
 * Vitest tourne en environnement node et ne monte aucun composant : la source
 * est le seul endroit où cette régression se voit.
 */
function liveTemplate(string $component): string
{
    $source = File::get(resource_path("js/layouts/console/{$component}.vue"));

    expect(preg_match('#<template>(.*)</template>#s', $source, $matches))->toBe(1);

    return preg_replace('#<!--.*?-->#s', '', $matches[1]);
}

test('the space chip renders the space name and its complement', function () {
    $template = liveTemplate('ConsoleSpaceChip');

    expect($template)
        ->toContain('{{ space.name }}')
        ->toContain('{{ space.complement }}');
});

test('the top bar mounts the space chip', function () {
    expect(liveTemplate('ConsoleTopBar'))->toContain('<ConsoleSpaceChip');
});

test('the screen header mounts the space chip on the band', function () {
    expect(liveTemplate('ConsoleHeader'))->toContain('<ConsoleSpaceChip');
});

test('the band variant of the chip leaves its display to the header', function () {
    // `.space-chip.on-band` pèse deux classes : un `display` posé là écrasait
    // le `display: none` de l'en-tête, et la variante blanche du bandeau vert
    // s'affichait sur bureau, illisible sur fond clair.
    $source = File::get(resource_path('js/layouts/console/ConsoleSpaceChip.vue'));

    expect(preg_match('#\.space-chip\.on-band\s*\{([^}]*)\}#', $source, $matches))->toBe(1)
        ->and(preg_replace('#/\*.*?\*/#s', '', $matches[1]))->not->toMatch('/\bdisplay\s*:/');
});

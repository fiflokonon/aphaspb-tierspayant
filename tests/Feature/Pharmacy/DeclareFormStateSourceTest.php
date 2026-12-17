<?php

use Illuminate\Support\Facades\File;

/**
 * Après une déclaration, le serveur renvoie sur l'assureur suivant, rendu par
 * le même composant Declare. Inertia garde l'état local par défaut après un
 * POST ou un DELETE : les montants, versements et note de l'assureur précédent
 * restaient alors dans le formulaire.
 *
 * `<Form>` n'a pas de prop preserveState : un attribut `preserve-state` y est
 * ignoré sans erreur. L'option passe par la prop `options`.
 *
 * Vitest ne monte aucun composant : ce test lit la source, sans ses
 * commentaires HTML.
 */
function declareSource(): string
{
    return preg_replace('#<!--.*?-->#s', '', File::get(resource_path('js/pages/pharmacy/Declare.vue')));
}

test('the declaration form keeps its state only on validation errors', function () {
    expect(preg_match('#<Form\s[^>]*action="/pharmacy/declare"[^>]*>#s', declareSource(), $matches))->toBe(1)
        ->and($matches[0])->toContain(':options="{ preserveState: \'errors\' }"');
});

test('the nil declaration and invoice deletion visits keep their state only on validation errors', function () {
    expect(preg_match('#<script\b[^>]*>(.*?)</script>#s', declareSource(), $matches))->toBe(1);

    $script = $matches[1];

    // « Pas de facture », retrait de la mention, suppression d'une facture.
    expect(preg_match_all('#router\.(post|delete)\(#', $script))->toBe(3)
        ->and(substr_count($script, "preserveState: 'errors'"))->toBe(3);
});

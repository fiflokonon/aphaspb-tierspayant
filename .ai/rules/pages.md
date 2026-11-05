---
paths:
  - 'resources/js/pages/**'
---

# Pages

## Les blocs `<style>` des pages doivent être scoped
Toujours écrire `<style scoped>`, jamais `<style>`, dans les pages et layouts.

Les pages portent chacune ~1000 lignes de CSS maison avec des noms de classe génériques (`.card-header`, `.intro-text`, `.message`, `.input-wrapper`). Sans `scoped`, ces règles sont globales et la dernière page visitée écrase le style des autres : `.card-header` valait `align-items: center` pour `admin/Insurers` et `flex-start` + bordure pour `pharmacy/Insurers`.

Rien ne détecte ça : ni eslint, ni prettier, ni vue-tsc, ni les tests. Le projet n'a pas de runner JS, le symptôme n'apparaît qu'au navigateur, et seulement en naviguant d'un écran à l'autre.

Le CSS des pages ne stylise que leur propre markup et le contenu de leurs slots (compilé dans le parent, donc porteur du même attribut de scope). Si un jour une règle doit viser l'intérieur d'un composant enfant, l'envelopper dans `:deep()`.

## Un POST qui renvoie sur la même page garde l'état : preserveState 'errors'
Dans Inertia 3, `<Form>` et `router.post/put/patch/delete` ont `preserveState: true` par défaut. Si le serveur redirige vers une page rendue par le **même composant**, l'instance est réutilisée et les `ref()` initialisés depuis les props gardent leurs anciennes valeurs.

Constaté le 04/11/2026 sur `pharmacy/Declare.vue` : après une déclaration, l'assureur suivant s'ouvrait avec les montants, les versements et la note de l'assureur précédent.

Règle : sur un formulaire dont la redirection ramène au même composant avec d'autres données, poser `:options="{ preserveState: 'errors' }"` sur `<Form>` (ou `preserveState: 'errors'` pour `router.*`). L'état survit alors à un refus de validation et repart à zéro sinon.

**Piège :** `<Form>` n'a **pas** de prop `preserveState` (contrairement à `<Link>`). Un attribut `preserve-state="errors"` y est accepté sans erreur — ni vue-tsc, ni eslint ne le signalent — et tombe sur le `<form>` HTML : sans effet. Premier correctif écrit ainsi, vérifié inopérant au navigateur. Garde-fou : `tests/Feature/Pharmacy/DeclareFormStateSourceTest.php`.

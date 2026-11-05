---
paths:
  - 'app/Policies/**'
---

# Policies

## Une officine par titulaire, sauf mode multi-officine ouvert par l'admin
Décision du 05/11/2026. `PharmacyPolicy::create` n'autorise la création d'une officine que si l'utilisateur n'est titulaire (rôle owner) d'aucune, ou si `SettingsRepository::multiPharmacyOwnershipAllowed()` est vrai. Le réglage `multi_pharmacy_ownership` vaut 0 par défaut et se bascule sur la page admin « Pharmacies inscrites » (`admin.settings.multi-pharmacy`).

Seule la propriété compte : être membre d'autres officines n'empêche pas de créer la sienne. La règle refuse les nouvelles créations sans rien retirer : un titulaire qui possède déjà plusieurs officines les garde.

`CreatePharmacy` est le seul chemin qui fait un titulaire. L'inscription ne l'appelle que pour un compte sans officine, et les invitations ne peuvent pas donner le rôle owner (`PharmacyRole::assignable()`). Tout nouveau chemin de création doit passer par `can('create', Pharmacy::class)`.

Tests : un `User::factory()->create()` est déjà titulaire. Un test qui crée une officine part de `notOnboarded()` ou active le réglage.

## Invitation de membres éteinte (hors périmètre)
Décision du 05/11/2026 : inviter des membres est hors périmètre (l'invité doit déjà avoir un compte Joomla dans le bon groupe, rien ne le crée). Interrupteur `config('app.member_invitations')` / env `MEMBER_INVITATIONS_ENABLED`, faux par défaut, lu via `PharmacyInvitation::enabled()`.

Éteint : `PharmacyPolicy::inviteMember`/`cancelInvitation` refusent, `toPharmacyPermissions` met canCreate/CancelInvitation à false, l'écran officine reçoit `invitations: []`, le scope `pendingForEmail` ne renvoie rien (cloche, centre de notifications, tableau de bord passent tous par lui), accept/decline répondent 404. Tout nouvel affichage d'invitations doit passer par ce scope.

Tests : les fichiers qui testent l'invitation la rallument dans leur beforeEach ; `MemberInvitationsDisabledTest` verrouille l'état éteint.

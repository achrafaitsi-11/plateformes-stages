# NEXORA : plateforme de gestion des offres de stages

![NEXORA](public/assets/img/nexora/nexora-logo-inline-light.svg)

*Your next opportunity starts here.*

Projet 10, ENSA El Jadida. PHP 8.1+, MySQL/MariaDB, Bootstrap 5. Remise : **samedi 12 décembre 2026**.

Cahier des charges : `docs/cahier_des_charges.md`. Tableau de suivi : voir le lien partagé par M1.

## Installation locale (XAMPP)

1. Installer XAMPP avec PHP 8.1 ou plus (extension `fileinfo` activée) et démarrer Apache + MySQL.
2. Cloner le dépôt dans `htdocs/` : `git clone <url> plateformes-stages`.
3. Copier `config/config.example.php` en `config/config.php` (ce fichier n'est jamais versionné). `BASE_URL` est détectée automatiquement ; par défaut, les emails sont simulés (`MAIL_MODE = 'simulation'`) : ils sont écrits dans `storage/mails/` et le lien de vérification s'affiche à l'écran.
4. Importer les 4 fichiers SQL **dans cet ordre** (phpMyAdmin > Importer, ou en ligne de commande) :

   | Ordre | Fichier | Contenu |
   |---|---|---|
   | 1 | `sql/schema.sql` | Crée la base `stages` et toutes les tables |
   | 2 | `sql/seed_referentiels.sql` | 20 catégories de stage et 146 compétences |
   | 3 | `sql/seed.sql` | Comptes de démonstration de base, 5 offres, 5 candidatures |
   | 4 | `sql/seed_demo_riche.sql` | Facultatif mais conseillé pour la démo : 13 écoles ENSA, 61 entreprises, ~290 offres, 42 étudiants, stages et messages |

   ```bash
   mysql -u root < sql/schema.sql
   mysql -u root stages < sql/seed_referentiels.sql
   mysql -u root stages < sql/seed.sql
   mysql -u root stages < sql/seed_demo_riche.sql
   ```

   Les seeds sont rejouables (`INSERT IGNORE`). Sur une base créée avant le 8 décembre, appliquer aussi les fichiers de `sql/migrations/` (une seule fois) ; une base neuve n'en a pas besoin.
5. Ouvrir `http://localhost/plateformes-stages/public/healthcheck.php` : tout doit afficher OK (base, PHP, `fileinfo`, dossiers de `storage/` inscriptibles).
6. Se connecter sur `http://localhost/plateformes-stages/public/login.php` avec un compte de démonstration (voir plus bas).

Test du score de matching, sans base de données : `php tests/test_matching.php`.

## Fonctionnalités

| Espace | Ce qu'on peut faire |
|---|---|
| Public | Accueil avec compteurs et aperçu des offres, offres publiques (aperçu limité), inscription étudiant / entreprise / responsable pédagogique (code d'invitation), vérification d'email, mot de passe oublié (lien de 30 min à usage unique) |
| Étudiant | Profil complet (formation, CV, compétences, expériences, projets, langues, certifications, préférences, % de complétude), recherche d'offres avec filtres et pagination, offres compatibles classées par score, favoris, candidature (une par offre, avant la date limite), suivi et retrait, confirmer ou décliner une acceptation, journal de stage et dépôt du rapport, statistiques |
| Entreprise | Profil et tableau de bord, offres (brouillon, publication, duplication, clôture, expiration automatique), candidatures filtrables avec score, profil du candidat (CV, lettre), refus motivé, entretiens, acceptation, notes privées, stagiaires, export CSV |
| Responsable pédagogique | Tableau de bord, étudiants de son établissement, validation des stages et choix de l'encadrant, suivi (journal commenté), rapports (versions et statuts), évaluation, attestation imprimable, export CSV. Il ne voit que les étudiants de son établissement |
| Administrateur | Validation des entreprises et des étudiants, utilisateurs (activer, suspendre, débloquer), invitations des responsables pédagogiques, domaines autorisés, paramètres, catégories et compétences, modération des offres, signalements, statistiques, journal d'audit |
| Partout | Notifications (cloche), messagerie liée à une candidature |

Sécurité : requêtes préparées, échappement des sorties, jeton CSRF sur chaque formulaire, blocage du compte après 5 échecs de connexion, contrôles d'accès par rôle et par propriétaire, fichiers déposés hors de la racine web (type vérifié avec `finfo`), en-têtes CSP, déconnexion après 30 min d'inactivité.

## Structure

| Dossier | Contenu |
|---|---|
| `public/` | Seules pages accessibles par le navigateur, un sous-dossier par rôle (`etudiant/`, `entreprise/`, `pedago/`, `admin/`) |
| `includes/` | Fonctions partagées (auth, csrf, upload, notifications, matching...) |
| `config/` | Configuration et connexion PDO |
| `sql/` | `schema.sql`, seeds, `migrations/` |
| `storage/` | Fichiers déposés (CV, justificatifs...), hors racine web |

## Règles d'équipe

- Une branche par tâche (`m3/offres-crud`), jamais de commit direct sur `main`. Pull request relue par au moins une personne.
- Schéma de base : on ne modifie pas `schema.sql` à la main une fois le socle fusionné. Ajouter `sql/migrations/NNN_description.sql` et le signaler dans la PR (relue par M1).
- Valeurs d'ENUM sans accents (`en_attente`, `presentiel`).
- Sécurité, non négociable : requêtes préparées PDO, `e()` sur toute sortie, `csrf_field()` + `csrf_check()` sur chaque POST, `requireRole()` puis vérification que la ressource appartient bien à l'utilisateur.
- Fonctions partagées : n'appeler que les contrats déjà définis dans `includes/` (`requireRole`, `notify`, `uploadFichier`, `changerStatutCandidature`, `creerStage`, `calculerScore`). Les stubs lèvent une exception ou renvoient une valeur neutre tant que leur propriétaire n'a pas livré.
- Aucun mot de passe, clé ou fichier utilisateur dans git.

## Comptes de démonstration

Mot de passe de **tous** les comptes : `Demo1234!` (local uniquement).

Avec `seed.sql` :

| Rôle | Email |
|---|---|
| Admin | admin@stages.test |
| Étudiants | etudiant1@stages.test, etudiant2@stages.test |
| Entreprises (validées) | entreprise1@stages.test, entreprise2@stages.test |
| Responsable pédagogique | pedago@stages.test |

`seed.sql` crée aussi 5 offres (3 publiées, 1 brouillon, 1 clôturée) et 5 candidatures à des statuts variés.

Avec `seed_demo_riche.sql` en plus : un responsable pédagogique par école (`pedago.ensaeljadida@stages.test`, `pedago.ensatanger@stages.test`, `pedago.ensaoujda@stages.test`...), des entreprises (`recrutement@atlasdigitallabs.test`, `recrutement@medinasoft.test`...) et des étudiants (`salma.kettani@stages.test`, `mehdi.sbai@stages.test`...). Quelques comptes sont volontairement en attente, rejetés ou suspendus pour montrer la validation côté admin.

## Helpers partagés (`includes/helpers.php`)

À utiliser par tous les modules, au lieu de réécrire la même chose :

| Besoin | Fonction |
|---|---|
| Page d'erreur propre | `erreur(404, 'Offre introuvable.')` |
| 404 si la ligne n'existe pas | `$offre = exigerTrouve($stmt->fetch());` |
| Contrôle de propriété (anti-IDOR) | `autoriser($offre['entreprise_id'] === currentProfileId('entreprises'));` |
| Pagination | `$p = paginer($total, 10);` puis `LIMIT $p['parPage'] OFFSET $p['offset']` et `afficherPagination($p);` |
| Lire un formulaire | `postTexte('titre', 200)`, `postEntier('id')` |
| Valider | `emailValide()`, `dateValide()`, `telephoneValide()` |

Le menu du haut s'adapte au rôle (`menuPourRole()`) : un lien apparaît tout seul quand sa page existe
(ex. `public/entreprise/offres.php`). Gardez ces noms de fichiers ou ajoutez-les dans `menuPourRole()`.

## Sécurité automatique (`includes/securite.php`)

Chargé par `bootstrap.php` : en-têtes CSP / X-Frame-Options / nosniff / Referrer-Policy, cookies de session stricts
et déconnexion après 30 min d'inactivité (`SESSION_INACTIVITE_MINUTES` dans `config.php`). Conséquences pour vos pages :

- **pas de `<script>` inline ni de `onclick="..."`** : mettez le JavaScript dans `public/assets/js/*.js` (sinon bloqué par la CSP) ;
- images : seulement celles du site (ou `data:`) ; scripts/styles externes : seulement `cdn.jsdelivr.net` ;
- si quelque chose « ne marche plus » côté JS ou image, ouvrez la console du navigateur (F12) : la CSP y indique ce qu'elle a bloqué.

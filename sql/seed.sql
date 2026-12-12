-- ============================================================================
-- Données de démonstration (M1). À importer APRÈS schema.sql (et seed_referentiels.sql de M5).
-- Mot de passe de TOUS les comptes ci-dessous : Demo1234!   (développement local uniquement)
-- Peut être réimporté : INSERT IGNORE sur les lignes de base.
-- ============================================================================
USE stages;

INSERT IGNORE INTO etablissements (id, nom, ville) VALUES (1, 'ENSA El Jadida', 'El Jadida');
INSERT IGNORE INTO filieres (id, etablissement_id, code, nom) VALUES
  (1, 1, 'GI',  'Génie Informatique'),
  (2, 1, 'CSI', 'Cybersécurité et Systèmes d''Information');
INSERT IGNORE INTO categories (id, nom) VALUES (1, 'Informatique'), (2, 'Cybersécurité');

SET @pwd = '$2y$10$dadC..5w3j1I.jGmXj0vturN3WB9OFOdcyxAKj7bhz1BJHe5CfTmu';

-- Comptes (statut actif, email vérifié)
INSERT INTO users (id, email, password_hash, role, statut, email_verifie_at) VALUES
  (1, 'admin@stages.test',     @pwd, 'admin',      'actif', NOW()),
  (2, 'etudiant1@stages.test', @pwd, 'etudiant',   'actif', NOW()),
  (3, 'etudiant2@stages.test', @pwd, 'etudiant',   'actif', NOW()),
  (4, 'entreprise1@stages.test', @pwd, 'entreprise', 'actif', NOW()),
  (5, 'entreprise2@stages.test', @pwd, 'entreprise', 'actif', NOW()),
  (6, 'pedago@stages.test',    @pwd, 'pedago',     'actif', NOW())
ON DUPLICATE KEY UPDATE email = email;

INSERT INTO responsables_pedago (id, user_id, nom, prenom, etablissement_id, departement, grade) VALUES
  (1, 6, 'Alami', 'Karim', 1, 'Génie Informatique', 'Professeur')
ON DUPLICATE KEY UPDATE user_id = user_id;

INSERT INTO etudiants (id, user_id, nom, prenom, cne, ville, etablissement_id, filiere_id, niveau, annee_universitaire, encadrant_pedago_id) VALUES
  (1, 2, 'Benani',  'Salma', 'R130000001', 'El Jadida',  1, 1, '2eme annee', '2026-2027', 1),
  (2, 3, 'Idrissi', 'Omar',  'R130000002', 'Casablanca', 1, 2, '2eme annee', '2026-2027', 1)
ON DUPLICATE KEY UPDATE user_id = user_id;

INSERT INTO entreprises (id, user_id, raison_sociale, secteur, ice, rc, ville, rep_nom, rep_prenom, rep_fonction, rep_email, statut_validation, valide_par, valide_le) VALUES
  (1, 4, 'TechAtlas SARL', 'Informatique', '001234567000011', 'RC-CASA-1001', 'Casablanca', 'Tazi',   'Nadia', 'DRH', 'rh@techatlas.test', 'validee', 1, NOW()),
  (2, 5, 'SecuMaroc SA',   'Cybersécurité', '001234567000022', 'RC-RABAT-2002', 'Rabat',      'Fassi',  'Youssef', 'Directeur', 'contact@secumaroc.test', 'validee', 1, NOW())
ON DUPLICATE KEY UPDATE user_id = user_id;

-- Notifications de démonstration pour etudiant1 (ids fixes : réimportable sans doublons)
INSERT INTO notifications (id, user_id, type, message, lien, lue) VALUES
  (1, 2, 'compte_valide',       'Bienvenue ! Votre compte est actif.',                              '/index.php',                      1),
  (2, 2, 'candidature_statut',  'Votre candidature a été présélectionnée par TechAtlas SARL.',     '/etudiant/mes_candidatures.php',  0),
  (3, 2, 'message',             'Nouveau message de TechAtlas SARL.',                              '/index.php',                      0)
ON DUPLICATE KEY UPDATE message = VALUES(message);

-- ============================================================================
-- Offres, CV et candidatures de démonstration (ids fixes : réimportable sans doublons)
-- Ne dépend pas de seed_referentiels.sql : seules les catégories 1 et 2 ci-dessus sont utilisées.
-- ============================================================================

INSERT INTO offres (id, entreprise_id, titre, categorie_id, type_stage, description, objectifs, duree_semaines,
                    date_debut, date_fin, date_limite, nb_postes, mode, ville, remunere, montant,
                    filieres_visees, niveaux_vises, statut) VALUES
  (1, 1, 'Stage PFE : développeur web PHP/MySQL', 1, 'fin_etudes',
   'Participation au développement d''une plateforme web interne : conception de pages, requêtes MySQL, tests.',
   'Livrer deux modules fonctionnels et leur documentation.', 16,
   '2027-02-15', '2027-06-04', '2027-01-31', 2, 'hybride', 'Casablanca', 1, 3000.00,
   '["GI"]', '["2eme annee"]', 'publiee'),
  (2, 1, 'Stage technique : administration de serveurs Linux', 1, 'technique',
   'Supervision de serveurs Linux, sauvegardes, scripts d''automatisation.',
   'Mettre en place une supervision et documenter les procédures.', 8,
   '2027-02-01', '2027-03-26', '2027-01-15', 1, 'presentiel', 'Casablanca', 0, NULL,
   '["GI","CSI"]', '["2eme annee"]', 'publiee'),
  (3, 2, 'Stage PFE : analyste SOC et détection d''intrusions', 2, 'fin_etudes',
   'Analyse d''alertes, règles de détection, rédaction de rapports d''incident.',
   'Proposer et tester cinq nouvelles règles de détection.', 24,
   '2027-02-15', '2027-07-30', '2027-01-31', 1, 'presentiel', 'Rabat', 1, 4000.00,
   '["CSI"]', '["2eme annee"]', 'publiee'),
  (4, 2, 'Stage d''observation : sensibilisation à la cybersécurité', 2, 'observation',
   'Découverte des métiers de la cybersécurité et aide à une campagne de sensibilisation.',
   NULL, 4,
   '2027-03-01', '2027-03-26', '2027-02-15', 3, 'distance', 'Rabat', 0, NULL,
   '["GI","CSI"]', '["1ere annee","2eme annee"]', 'brouillon'),
  (5, 1, 'Stage data : tableaux de bord (clôturée)', 1, 'technique',
   'Mise en place de tableaux de bord de suivi pour la direction.',
   NULL, 8,
   '2026-10-01', '2026-11-26', '2026-09-15', 1, 'presentiel', 'Casablanca', 0, NULL,
   '["GI"]', '["2eme annee"]', 'cloturee')
ON DUPLICATE KEY UPDATE titre = VALUES(titre), statut = VALUES(statut);

-- CV de démonstration : le fichier storage/cv/demo-cv.pdf est versionné avec le dépôt
INSERT INTO cv (id, etudiant_id, fichier, nom, principal) VALUES
  (1, 1, 'demo-cv.pdf', 'CV Salma Benani', 1),
  (2, 2, 'demo-cv.pdf', 'CV Omar Idrissi', 1)
ON DUPLICATE KEY UPDATE fichier = VALUES(fichier), nom = VALUES(nom), etudiant_id = VALUES(etudiant_id);

INSERT INTO candidatures (id, etudiant_id, offre_id, cv_id, lettre_motivation, statut, motif_refus, score_matching, date_entretien, lieu_entretien) VALUES
  (1, 1, 1, 1, 'Passionnée par le développement web, je souhaite mettre en pratique PHP et MySQL.', 'preselectionnee', NULL, NULL, NULL, NULL),
  (2, 1, 2, 1, 'Intéressée par l''administration système.', 'refusee', 'Profil non adapté à ce stage.', NULL, NULL, NULL),
  (3, 2, 1, 2, 'Je souhaite rejoindre votre équipe de développement.', 'entretien_planifie', NULL, NULL, '2026-12-10 10:00:00', 'Locaux de TechAtlas, Casablanca'),
  (4, 2, 3, 2, 'Mon cursus en cybersécurité correspond à votre besoin.', 'acceptee', NULL, NULL, NULL, NULL),
  (5, 2, 2, 2, 'Candidature retirée après acceptation d''une autre offre.', 'retiree', NULL, NULL, NULL, NULL)
ON DUPLICATE KEY UPDATE statut = VALUES(statut), cv_id = VALUES(cv_id);

INSERT INTO historique_candidature (id, candidature_id, ancien_statut, nouveau_statut, par_user_id) VALUES
  (1, 1, 'envoyee', 'preselectionnee', 4),
  (2, 2, 'envoyee', 'refusee', 4),
  (3, 3, 'envoyee', 'entretien_planifie', 4),
  (4, 4, 'envoyee', 'acceptee', 5),
  (5, 5, 'envoyee', 'retiree', 3)
ON DUPLICATE KEY UPDATE nouveau_statut = VALUES(nouveau_statut);

-- Domaines email autorisés (étudiants, responsables pédagogiques) et liste noire entreprises (T04)
INSERT IGNORE INTO domaines_autorises (domaine, type) VALUES
  ('etu.ucd.ac.ma', 'etudiant'),
  ('ucd.ac.ma', 'etudiant'),
  ('ucd.ac.ma', 'pedago'),
  ('ensaj.ucd.ac.ma', 'pedago'),
  ('gmail.com', 'blacklist_entreprise'),
  ('yahoo.com', 'blacklist_entreprise'),
  ('yahoo.fr', 'blacklist_entreprise'),
  ('hotmail.com', 'blacklist_entreprise'),
  ('hotmail.fr', 'blacklist_entreprise'),
  ('outlook.com', 'blacklist_entreprise'),
  ('outlook.fr', 'blacklist_entreprise'),
  ('live.com', 'blacklist_entreprise'),
  ('live.fr', 'blacklist_entreprise'),
  ('msn.com', 'blacklist_entreprise'),
  ('icloud.com', 'blacklist_entreprise'),
  ('me.com', 'blacklist_entreprise'),
  ('proton.me', 'blacklist_entreprise'),
  ('protonmail.com', 'blacklist_entreprise'),
  ('gmx.com', 'blacklist_entreprise'),
  ('aol.com', 'blacklist_entreprise'),
  ('yandex.com', 'blacklist_entreprise'),
  ('mail.com', 'blacklist_entreprise');

-- M4 : justificatif PDF facultatif pour chaque certification.
-- À exécuter UNE fois sur une base déjà créée (phpMyAdmin > SQL, ou : mysql -u root -p NOM_BASE < ce_fichier.sql).
-- Sur une base neuve, schema.sql contient déjà la colonne.
ALTER TABLE certifications ADD COLUMN fichier VARCHAR(255) NULL AFTER date_obtention;

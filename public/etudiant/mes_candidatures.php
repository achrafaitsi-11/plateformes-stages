<?php
/** Ancien nom de la page : la notification de démonstration (seed.sql) pointe encore ici. */
require __DIR__ . '/../../includes/bootstrap.php';
requireRole('etudiant');
redirect('/etudiant/candidatures.php');

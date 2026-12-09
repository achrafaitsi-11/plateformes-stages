<?php
/**
 * Thèmes de couleur de l'espace étudiant (M4) : identifiant, nom, description.
 * Les couleurs de chaque thème sont dans public/assets/css/etudiant.css (section 29).
 * Le choix est mémorisé dans le cookie « etu_theme » (écrit par etudiant.js, relu ici pour éviter tout clignotement).
 */
const ETU_THEMES = [
    'glacier' => ['Glacier', 'Ardoise et bleu glace'],
    'lime' => ['Lime Électrique', 'Marine profond et citron vif'],
    'bleuet' => ['Bleuet', 'Encre noire et bleu vif'],
    'citron' => ['Citron Nocturne', 'Noir minuit et vert citron'],
    'corail' => ['Corail Marine', 'Bleu marine et corail'],
    'abysse' => ['Abysse', 'Bleu profond et cyan'],
    'lagon' => ['Lagon', 'Turquoise et nacre'],
    'bordeaux' => ['Bordeaux', 'Vin profond et rose ancien'],
    'rose' => ['Rose Poudré', 'Prune douce et rose pâle'],
    'egypte' => ['Bleu Égypte', 'Bleu royal et rouge écarlate'],
    'chantier' => ['Chantier', 'Noir graphite et jaune signal'],
    'emeraude' => ['Émeraude', 'Vert profond et champagne'],
    'sauge' => ['Sauge et Cacao', 'Chocolat, sauge et crème'],
    'anthracite' => ['Anthracite Électrique', 'Gris anthracite et bleu électrique'],
    'foret' => ['Forêt Vive', 'Sous-bois et vert acide'],
    'polaire' => ['Nuit Polaire', 'Nuit bleutée et glace'],
    'brume' => ['Brume Verte', 'Vert de gris et brume'],
    'orage' => ['Orage Orange', 'Gris orage et orange sécurité'],
    'desert' => ['Désert Solaire', 'Olive, sable et jaune soleil'],
    'rouge' => ['Rouge Polaire', 'Bleu glacier et rouge course'],
];
const ETU_THEME_DEFAUT = 'glacier';

/** Thème choisi par l'étudiant (cookie validé contre la liste fermée). */
function etuThemeCourant(): string
{
    $c = $_COOKIE['etu_theme'] ?? '';
    return is_string($c) && isset(ETU_THEMES[$c]) ? $c : ETU_THEME_DEFAUT;
}

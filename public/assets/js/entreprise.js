'use strict';

document.addEventListener('DOMContentLoaded', function () {
  // Confirmations sécurisées sans onclick inline (CSP)
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      var msg = form.getAttribute('data-confirm') || 'Confirmer cette action ?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  // Affichage conditionnel du montant mensuel selon la case "Rémunéré"
  var remunereCb = document.getElementById('remunere');
  var montantWrap = document.getElementById('montant-wrap');
  if (remunereCb && montantWrap) {
    var syncMontant = function () {
      montantWrap.classList.toggle('d-none', !remunereCb.checked);
    };
    remunereCb.addEventListener('change', syncMontant);
    syncMontant();
  }

  // Aperçu en direct du formulaire d'offre (Section 5)
  var btnApercu = document.getElementById('btn-apercu-offre');
  var zoneApercu = document.getElementById('zone-apercu-offre');
  if (btnApercu && zoneApercu) {
    btnApercu.addEventListener('click', function () {
      var val = function (id) {
        var el = document.getElementById(id);
        return el ? el.value.trim() : '';
      };
      var selText = function (id) {
        var el = document.getElementById(id);
        return (el && el.selectedIndex >= 0) ? el.options[el.selectedIndex].text : '';
      };
      var titre = val('titre') || '(Sans titre)';
      var type = selText('type_stage');
      var mode = selText('mode');
      var ville = val('ville') || 'Non précisée';
      var duree = val('duree_semaines') ? val('duree_semaines') + ' semaines' : 'Non précisée';
      var desc = val('description') || '(Aucune description)';
      var obj = val('objectifs');

      var setText = function (id, txt) {
        var el = document.getElementById(id);
        if (el) el.textContent = txt;
      };
      setText('apercu-titre', titre);
      setText('apercu-meta', [type, mode, ville, duree].filter(Boolean).join(' · '));
      setText('apercu-description', desc);
      setText('apercu-objectifs', obj || 'Non précisés');
      zoneApercu.classList.remove('d-none');
      zoneApercu.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
  }

  // Remplir le champ motif de refus depuis un motif prédéfini
  var selectMotif = document.getElementById('motif_predefini');
  var champMotif = document.getElementById('motif_refus');
  if (selectMotif && champMotif) {
    selectMotif.addEventListener('change', function () {
      if (selectMotif.value !== '') {
        champMotif.value = selectMotif.value;
      }
    });
  }
});

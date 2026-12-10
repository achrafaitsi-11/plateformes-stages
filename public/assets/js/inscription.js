// Filtrage des filières selon l'établissement sélectionné (compatible CSP, sans script inline).
document.addEventListener('DOMContentLoaded', function () {
  var etabSelect = document.getElementById('etablissement_id');
  var filiereSelect = document.getElementById('filiere_id');
  if (!etabSelect || !filiereSelect) {
    return;
  }

  var toutesOptions = Array.from(filiereSelect.querySelectorAll('option[data-etablissement]'));

  function filtrerFilieres() {
    var etabId = etabSelect.value;
    var selectionValide = false;
    toutesOptions.forEach(function (opt) {
      var visible = !etabId || opt.getAttribute('data-etablissement') === etabId;
      opt.hidden = !visible;
      opt.disabled = !visible;
      if (visible && opt.selected) {
        selectionValide = true;
      }
    });
    if (!selectionValide) {
      filiereSelect.value = '';
    }
  }

  etabSelect.addEventListener('change', filtrerFilieres);
  filtrerFilieres();
});

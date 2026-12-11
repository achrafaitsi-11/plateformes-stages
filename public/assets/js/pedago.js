document.addEventListener('DOMContentLoaded', function () {
  var btnImprimer = document.querySelector('[data-action="imprimer-attestation"]');
  if (btnImprimer) {
    btnImprimer.addEventListener('click', function () {
      window.print();
    });
  }
});

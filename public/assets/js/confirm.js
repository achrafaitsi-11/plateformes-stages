// Demande une confirmation avant d'envoyer un formulaire portant data-confirm="message".
// (La CSP interdit onclick/onsubmit inline : on passe par ce fichier.)
document.addEventListener('submit', function (evt) {
  var form = evt.target;
  var message = form.getAttribute ? form.getAttribute('data-confirm') : null;
  if (message && !window.confirm(message)) {
    evt.preventDefault();
  }
});

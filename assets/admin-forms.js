// admin-forms.js — Insertion des templates de destinataires (externalisé pour CSP)
// Zéro dépendance, vanilla JS — chargé via assets.php?type=js&file=admin-forms avec nonce CSP
(function() {
  'use strict';

  document.addEventListener('click', function(e) {
    var target = e.target;
    if (!(target instanceof Element) || !target.matches('[data-insert-template]')) return;

    var template = target.getAttribute('data-insert-template');
    var details = target.closest('details');
    var input = details ? details.querySelector('input[name="email"]') : null;
    if (template === null || !input) return;

    input.value = template;
    input.focus();
  });
})();

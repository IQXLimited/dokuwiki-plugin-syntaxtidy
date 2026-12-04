/**
 * syntaxtidy admin: the "All" checkbox ticks or unticks every page.
 */
document.addEventListener('change', function (e) {
    if (!e.target.matches || !e.target.matches('[data-syntaxtidy-all]')) return;
    var form = e.target.closest('[data-syntaxtidy]');
    if (!form) return;
    form.querySelectorAll('input[name="pages[]"]').forEach(function (b) { b.checked = e.target.checked; });
});

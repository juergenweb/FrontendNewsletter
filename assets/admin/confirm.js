/**
 * FrontendNewsletter: forms with data-fnl-confirm ask once more before they are sent
 */
document.addEventListener('submit', function (event) {
    var question = event.target.getAttribute && event.target.getAttribute('data-fnl-confirm');
    if (question && !window.confirm(question)) {
        event.preventDefault();
    }
}, true);

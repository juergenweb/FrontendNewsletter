/**
 * FrontendNewsletter: "Check links" without leaving the page, so that unsaved changes in the editor are kept
 */
document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.hasAttribute || !form.hasAttribute('data-fnl-check-links')) {
        return;
    }
    event.preventDefault();
    var button = form.querySelector('button');
    var status = form.querySelector('[role=status]');
    button.disabled = true;
    status.textContent = form.getAttribute('data-busy');
    fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        credentials: 'same-origin',
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    }).then(function (response) {
        if (!response.ok) {
            throw new Error();
        }
        return response.json();
    }).then(function (data) {
        if (!data.html) {
            throw new Error(data.error || '');
        }
        var section = document.getElementById('fnl-send');
        var time = section.querySelector('[name=time]');
        section.outerHTML = data.html;
        section = document.getElementById('fnl-send');
        var newTime = section.querySelector('[name=time]');
        if (time && newTime) {
            newTime.value = time.value;
        }
        var again = section.querySelector('[data-fnl-check-links] button');
        if (again) {
            again.focus({preventScroll: true});
        }
    }).catch(function (error) {
        button.disabled = false;
        // messages of the browser are no help here
        status.textContent = error.constructor === Error && error.message ? error.message : form.getAttribute('data-error');
    });
});

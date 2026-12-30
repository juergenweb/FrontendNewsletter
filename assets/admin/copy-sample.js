/**
 * FrontendNewsletter: button below a sample text in the module configuration, copies the text into the editor above.
 * On multi-language sites the open language tab gets the text in its language.
 */
$(function () {
    $('.FnlSample').each(function () {
        var box = this;
        var name = box.getAttribute('data-field');
        var texts = JSON.parse(box.getAttribute('data-texts')); // id of the language => HTML, 0: default language
        var status = box.querySelector('[role=status]');

        function currentId() {
            var open = $('textarea').filter(function () {
                return this.id.replace(/__\d+$/, '') === 'Inputfield_' + name && $('#langTab_' + this.id).is(':visible');
            });
            return open.length === 1 ? open[0].id : 'Inputfield_' + name;
        }

        box.querySelector('button').addEventListener('click', function () {
            var id = currentId();
            var language = (id.match(/__(\d+)$/) || [])[1] || 0;
            var area = document.getElementById(id);
            var ck = window.CKEDITOR && CKEDITOR.instances[id];
            var tiny = window.tinymce && tinymce.get(id);
            var old = new DOMParser().parseFromString(ck ? ck.getData() : tiny ? tiny.getContent() : area.value, 'text/html').body;
            if ((old.textContent.trim() || old.querySelector('img')) && !window.confirm(box.getAttribute('data-confirm'))) {
                return;
            }
            if (ck) {
                ck.setData(texts[language]);
            } else if (tiny) {
                tiny.setContent(texts[language]);
                tiny.setDirty(true);
            } else {
                area.value = texts[language];
            }
            $(area).trigger('change');
            status.textContent = box.getAttribute('data-done');
            area.closest('.Inputfield').scrollIntoView({block: 'start', behavior: 'smooth'});
        });
    });
});

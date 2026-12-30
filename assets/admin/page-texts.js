/**
 * FrontendNewsletter: copy texts and images of the linked page into the newsletter
 */
$(function () {
    var box = document.getElementById('fnl-page-texts');
    var $page = $('#Inputfield_page_id');
    if (!box || !$page.length) {
        return;
    }
    var wrapper = $(box).closest('.Inputfield');
    var label = JSON.parse(box.getAttribute('data-labels'));
    var defaultLanguage = parseInt(box.getAttribute('data-default-language'), 10) || 0;
    var request = 0;
    var used = {}; // editors in which the cursor has been
    var lastEditor = ''; // the last one of them

    /** Id of a field, on multi-language sites there is one per language */
    function fieldId(name, language) {
        return 'Inputfield_' + name + (language && language !== defaultLanguage ? '__' + language : '');
    }

    function isBody(id) {
        return /^Inputfield_body(__\d+)?$/.test(id);
    }

    /** Open the tab of a language. A click on the open tab would be a double click for the core. */
    function openTab(id) {
        var pane = $('#langTab_' + id);
        if (pane.length && !pane.hasClass('LanguageSupportCurrent')) {
            pane.closest('.langTabs').find('a[href="#langTab_' + id + '"]').trigger('click');
        }
    }

    function element(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text) {
            node.textContent = text;
        }
        return node;
    }

    function button(text, outline, click) {
        var node = element('button', 'FnlBtn' + (outline ? ' FnlBtn--outline' : ''), text);
        node.type = 'button';
        node.addEventListener('click', click);
        return node;
    }

    // ---------------------------------------------------------------- editor

    function watch(editor, id) {
        editor.on('focus', function () {
            used[id] = true;
            lastEditor = id;
        });
    }
    if (window.CKEDITOR) {
        CKEDITOR.on('instanceReady', function (event) {
            if (isBody(event.editor.name)) {
                watch(event.editor, event.editor.name);
            }
        });
        $.each(CKEDITOR.instances, function (id, editor) {
            if (isBody(id)) {
                watch(editor, id);
            }
        });
    }
    if (window.tinymce) {
        tinymce.on('AddEditor', function (event) {
            if (isBody(event.editor.id)) {
                watch(event.editor, event.editor.id);
            }
        });
        tinymce.get().forEach(function (editor) {
            if (isBody(editor.id)) {
                watch(editor, editor.id);
            }
        });
    }
    $('textarea').on('focus', function () {
        used[this.id] = true;
        if (isBody(this.id)) {
            lastEditor = this.id;
        }
    });

    /** An editor in a tab that has just been opened may still be loading: wait up to 3 seconds */
    function whenReady(id, callback, tries) {
        var ck = window.CKEDITOR && CKEDITOR.instances[id];
        var tiny = window.tinymce && $('#' + id).closest('.InputfieldTinyMCE').length;
        var ready = ck ? ck.status === 'ready' : !tiny || (tinymce.get(id) && tinymce.get(id).initialized);
        tries = tries || 0;
        if (ready || tries >= 30) {
            callback();
            return;
        }
        window.setTimeout(function () {
            whenReady(id, callback, tries + 1);
        }, 100);
    }

    /** CKEditor adds a single paragraph to the text at the cursor: move the cursor to a new paragraph first */
    function ownParagraph(editor, range) {
        var block = editor.elementPath(range.startContainer).block;
        if (!block || !/^(p|h[1-6])$/.test(block.getName()) || (!block.getText().trim() && !block.findOne('img'))) {
            return;
        }
        var parts = range.splitBlock('p');
        var paragraph = new CKEDITOR.dom.element('p', editor.document);
        if (parts.previousBlock) {
            paragraph.insertAfter(parts.previousBlock);
        } else {
            paragraph.insertBefore(parts.nextBlock);
        }
        paragraph.appendBogus();
        range.moveToElementEditStart(paragraph);
    }

    /** Insert at the cursor, without the cursor at the end. Existing text is never replaced. */
    function insert(html, editorId) {
        var atCursor = used[editorId]; // before focus() changes it
        var editor = window.CKEDITOR && CKEDITOR.instances[editorId];
        if (editor && editor.mode === 'wysiwyg') {
            editor.focus();
            var range = atCursor && editor.getSelection() ? editor.getSelection().getRanges()[0] : null;
            if (range) {
                range.collapse(false);
            } else {
                range = editor.createRange();
                range.moveToElementEditEnd(editor.editable());
            }
            ownParagraph(editor, range);
            range.select();
            editor.insertHtml(html);
            return;
        }
        editor = window.tinymce && tinymce.get(editorId);
        if (editor && editor.initialized) {
            if (atCursor) {
                editor.selection.collapse(false);
            } else {
                editor.selection.select(editor.getBody(), true);
                editor.selection.collapse(false);
            }
            editor.focus();
            editor.insertContent(html);
            return;
        }
        // source view of CKEditor or a textarea without editor
        var ck = window.CKEDITOR && CKEDITOR.instances[editorId];
        var area = ck && ck.mode === 'source' ? ck.editable().$ : document.getElementById(editorId);
        var position = atCursor || ck ? area.selectionEnd : area.value.length;
        area.value = area.value.slice(0, position) + html + area.value.slice(position);
        area.selectionStart = area.selectionEnd = position + html.length;
        $(area).trigger('input').trigger('change');
        if (ck) {
            ck.fire('change');
        }
    }

    /** Insert in the editor of a language and show it */
    function insertInto(html, language) {
        var editorId = fieldId('body', language);
        openTab(editorId);
        whenReady(editorId, function () {
            insert(html, editorId);
            document.getElementById(editorId).closest('.Inputfield').scrollIntoView({block: 'start'});
        });
    }

    // ---------------------------------------------------------------- selection

    /** Select for the language of the inserted content */
    function languageSelect(languages, current, change) {
        var line = element('label', 'FnlTexts__language', label.language + ' ');
        var select = element('select', 'uk-select');
        languages.forEach(function (language) {
            var option = element('option', '', language.title);
            option.value = language.id;
            option.selected = language.id === current;
            select.appendChild(option);
        });
        select.addEventListener('change', function () {
            change(parseInt(select.value, 10));
        });
        line.appendChild(select);
        return line;
    }

    /** Fields of a POST request with the token of the form */
    function withToken(values) {
        var token = $('#fnl-edit ._post_token');
        values[token.attr('name')] = token.val();
        return values;
    }

    /**
     * Images to choose from, with size, link and button
     * @param container
     * @param groups fields with images
     * @param options id: page of the images, language, link: function that returns the id of the page to link to,
     * linkText: empty for no link, noLegend: true for only one field
     */
    function showImages(container, groups, options) {
        var status = element('span', 'FnlTexts__status');
        status.setAttribute('role', 'status');
        var checks = [];
        groups.forEach(function (field) {
            var group = element('fieldset', 'FnlImages');
            if (!options.noLegend) {
                group.appendChild(element('legend', '', field.label));
            }
            field.images.forEach(function (image) {
                var item = element('label', 'FnlImages__item');
                var check = element('input', 'uk-checkbox');
                check.type = 'checkbox';
                check.value = image.id;
                checks.push(check);
                var picture = element('img');
                picture.src = image.thumb;
                picture.alt = image.alt || image.id.split(':').pop();
                picture.title = picture.alt;
                picture.loading = 'lazy';
                item.appendChild(check);
                item.appendChild(picture);
                group.appendChild(item);
            });
            container.appendChild(group);
        });

        var bar = element('div', 'FnlButtons FnlTexts__bar');
        var sizeLabel = element('label', '', label.size + ' ');
        var size = element('select', 'uk-select');
        Object.keys(label.sizes).forEach(function (key) {
            var option = element('option', '', label.sizes[key]);
            option.value = key;
            size.appendChild(option);
        });
        sizeLabel.appendChild(size);
        bar.appendChild(sizeLabel);
        var link = element('input', 'uk-checkbox');
        link.type = 'checkbox';
        if (options.linkText) {
            var linkLabel = element('label', 'FnlImages__link');
            linkLabel.appendChild(link);
            linkLabel.appendChild(document.createTextNode(' ' + options.linkText));
            bar.appendChild(linkLabel);
        }
        var insertButton = button(label.insert, false, function () {
            var ids = checks.filter(function (check) {
                return check.checked;
            }).map(function (check) {
                return check.value;
            });
            if (!ids.length) {
                status.textContent = label.chooseImage;
                return;
            }
            insertButton.disabled = true;
            status.textContent = label.loading;
            $.post(box.getAttribute('data-images-url'), withToken({
                id: options.id, language: options.language, size: size.value, link: link.checked ? options.link() : 0, images: ids
            }), null, 'json').done(function (answer) {
                if (!answer.html) {
                    status.textContent = label.imagesError;
                    return;
                }
                insertInto(answer.html, options.language);
                checks.forEach(function (check) {
                    check.checked = false;
                });
                status.textContent = label.imagesDone;
            }).fail(function () {
                status.textContent = label.imagesError;
            }).always(function () {
                insertButton.disabled = false;
            });
        });
        bar.appendChild(insertButton);
        bar.appendChild(status);
        container.appendChild(bar);
    }

    function show(data) {
        var status = element('span', 'FnlTexts__status');
        status.setAttribute('role', 'status');
        box.textContent = '';

        if (data.languages.length > 1) {
            box.appendChild(languageSelect(data.languages, data.language, load));
        }

        if (data.title) {
            var title = element('p', 'FnlTexts__title');
            title.appendChild(element('strong', '', data.title));
            title.appendChild(button(label.subject, true, function () {
                var id = fieldId('subject', data.language);
                openTab(id);
                $('#' + id).val(data.title).trigger('input').trigger('change');
                status.textContent = label.subjectDone;
            }));
            box.appendChild(title);
        }

        var boxes = [];
        if (data.texts.length) {
            var list = element('div', 'FnlTexts__list');
            data.texts.forEach(function (text) {
                var item = element('label', 'FnlTexts__item');
                var check = element('input', 'uk-checkbox');
                check.type = 'checkbox';
                boxes.push(check);
                var content = element('span');
                content.appendChild(element('strong', '', text.label));
                content.appendChild(element('span', 'FnlTexts__preview', text.preview || label.image));
                item.appendChild(check);
                item.appendChild(content);
                list.appendChild(item);
            });
            box.appendChild(list);
        } else {
            box.appendChild(element('p', '', label.empty));
        }

        var bar = element('div', 'FnlButtons FnlTexts__bar');
        if (data.texts.length) {
            bar.appendChild(button(label.insert, false, function () {
                var html = data.texts.filter(function (text, index) {
                    return boxes[index].checked;
                }).map(function (text) {
                    return text.html;
                }).join('\n');
                if (!html) {
                    status.textContent = label.choose;
                    return;
                }
                insertInto(html, data.language);
                boxes.forEach(function (check) {
                    check.checked = false;
                });
                status.textContent = label.done;
            }));
        }
        bar.appendChild(status);
        box.appendChild(bar);
        if (data.images.length) {
            box.appendChild(element('h3', 'FnlTexts__heading', label.images));
            showImages(box, data.images, {
                id: data.id,
                language: data.language,
                link: function () {
                    return data.id;
                },
                linkText: data.public ? label.link : '' // a link to a page that nobody can open would be useless
            });
        }
    }

    /** Own images can link to the linked page, if visitors can open it */
    function linkable(yes) {
        $('#fnl-own-images').toggleClass('FnlOwn--linkable', !!yes);
    }

    function load(language) {
        var id = parseInt($page.val(), 10) || 0;
        var current = ++request; // answers to older requests are ignored
        wrapper.toggle(id > 0);
        box.textContent = '';
        linkable(false);
        if (!id) {
            return;
        }
        box.appendChild(element('p', '', label.loading));
        $.getJSON(box.getAttribute('data-url'), {id: id, language: language || 0}).done(function (data) {
            if (current === request) {
                data.id = id;
                show(data);
                linkable(data.public);
            }
        }).fail(function () {
            if (current === request) {
                box.textContent = label.error;
            }
        });
    }

    $page.on('change', function () {
        load(0);
    });
    load(0);

    // ---------------------------------------------------------------- snippets

    /** Editor of the open language tab. Without tabs: the one in which the cursor has been, or the default language */
    function currentEditor() {
        var open = $('textarea').filter(function () {
            return isBody(this.id) && $('#langTab_' + this.id).is(':visible');
        });
        return open.length === 1 ? open[0].id : lastEditor || fieldId('body', 0);
    }

    function showSnippets(snippets) {
        var bar = document.getElementById('fnl-snippets');
        var manage = element('a', 'FnlSnippets__manage', snippets.length ? label.snippetManage : label.snippetNew);
        manage.href = bar.getAttribute('data-manage');
        manage.target = '_blank'; // the newsletter may have unsaved changes
        manage.addEventListener('click', function () {
            $(window).off('focus.fnlSnippets').one('focus.fnlSnippets', loadSnippets); // new snippets after coming back
        });
        var chosen = $(bar).find('select').val();
        bar.textContent = '';
        if (!snippets.length) {
            bar.appendChild(manage);
            return;
        }
        var status = element('span', 'FnlTexts__status');
        status.setAttribute('role', 'status');
        var line = element('label', '', label.snippets + ' ');
        var select = element('select', 'uk-select');
        select.appendChild(element('option', '', '')).value = '';
        snippets.forEach(function (snippet) {
            var option = element('option', '', snippet.title);
            option.value = snippet.id;
            option.selected = String(snippet.id) === chosen;
            select.appendChild(option);
        });
        line.appendChild(select);
        bar.appendChild(line);
        bar.appendChild(button(label.insert, true, function () {
            var snippet = snippets.filter(function (item) {
                return String(item.id) === select.value;
            })[0];
            if (!snippet) {
                status.textContent = label.snippetChoose;
                return;
            }
            var id = currentEditor();
            var language = (id.match(/__(\d+)$/) || [])[1];
            var translated = language ? snippet.translations[language] : snippet.body;
            whenReady(id, function () {
                insert(translated || snippet.body, id);
                status.textContent = translated ? label.snippetDone : label.snippetFallback;
            });
        }));
        bar.appendChild(manage);
        bar.appendChild(status);
    }

    function loadSnippets() {
        var bar = document.getElementById('fnl-snippets');
        if (bar) {
            $.getJSON(bar.getAttribute('data-url')).done(function (data) {
                showSnippets(data.snippets);
            }).fail(function () {
                bar.textContent = label.snippetError;
            });
        }
    }
    loadSnippets();

    // ---------------------------------------------------------------- own images

    var own = document.getElementById('fnl-own-images');
    if (!own) {
        return;
    }
    var pageField = document.getElementById('Inputfield_images_page_id');
    var file = own.querySelector('input[type=file]');
    var drop = own.querySelector('.FnlDrop');
    var note = own.querySelector('.FnlDrop__status');
    var list = own.querySelector('.FnlOwn');
    var edit = own.querySelector('.FnlOwn__edit');
    var languages = JSON.parse(own.getAttribute('data-languages'));
    var ownLanguage = parseInt(own.getAttribute('data-language'), 10) || 0;
    var waiting = [];
    var busy = false;
    var problems = [];

    function showOwn(data) {
        list.textContent = '';
        pageField.value = data.page || 0;
        edit.hidden = !data.edit || !data.images.length;
        edit.querySelector('a').href = data.edit || '#';
        if (!data.images.length) {
            return;
        }
        if (languages.length > 1) {
            list.appendChild(languageSelect(languages, ownLanguage, function (language) {
                ownLanguage = language;
                loadOwn();
            }));
        }
        showImages(list, data.images, {
            id: data.page,
            language: ownLanguage,
            link: function () {
                return parseInt($page.val(), 10) || 0;
            },
            linkText: label.linkOwn,
            noLegend: true
        });
    }

    function loadOwn() {
        var id = parseInt(pageField.value, 10) || 0;
        if (id) {
            $.getJSON(own.getAttribute('data-url'), {page: id, language: ownLanguage}).done(showOwn).fail(function () {
                note.textContent = label.imagesError;
            });
        }
    }

    /** One file after the other: the first one creates the page of the images */
    function uploadNext() {
        var current = waiting.shift();
        if (!current) {
            busy = false;
            note.textContent = problems.length ? problems.join(' ') : label.uploaded;
            problems = [];
            return;
        }
        busy = true;
        var max = parseInt(own.getAttribute('data-max'), 10);
        if (max && current.size > max) {
            problems.push(label.tooLarge.replace('%s', current.name));
            uploadNext();
            return;
        }
        note.textContent = label.uploading.replace('%s', current.name);
        var values = withToken({newsletter: own.getAttribute('data-newsletter'), page: pageField.value, language: ownLanguage});
        var form = new FormData();
        Object.keys(values).forEach(function (name) {
            form.append(name, values[name]);
        });
        form.append(own.getAttribute('data-field') + '[]', current);
        $.ajax({url: own.getAttribute('data-url'), method: 'POST', data: form, processData: false, contentType: false, dataType: 'json'}).done(function (data) {
            showOwn(data);
            if (data.errors.length) {
                problems.push(label.uploadError.replace('%s', current.name) + ' ' + data.errors.join(' '));
            }
        }).fail(function () {
            problems.push(label.uploadError.replace('%s', current.name));
        }).always(uploadNext);
    }

    function upload(files) {
        waiting = waiting.concat(Array.prototype.slice.call(files));
        if (!busy && waiting.length) {
            uploadNext();
        }
    }

    file.addEventListener('change', function () {
        upload(file.files);
        file.value = '';
    });
    ['dragenter', 'dragover'].forEach(function (name) {
        drop.addEventListener(name, function (event) {
            event.preventDefault();
            drop.classList.add('FnlDrop--over');
        });
    });
    ['dragleave', 'drop'].forEach(function (name) {
        drop.addEventListener(name, function (event) {
            event.preventDefault();
            drop.classList.remove('FnlDrop--over');
        });
    });
    drop.addEventListener('drop', function (event) {
        upload(event.dataTransfer.files);
    });
    $(edit).on('pw-modal-closed', 'a', loadOwn); // changes of the page editor
    loadOwn();
});

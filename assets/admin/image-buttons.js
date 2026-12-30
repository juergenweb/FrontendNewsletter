/**
 * FrontendNewsletter: a button "Edit image" that is always visible on every image in the editor. It opens the image
 * dialog of ProcessWire. The buttons lie above the editor and not in its document, so they never get into the newsletter.
 */
$(function () {
    var box = document.getElementById('fnl-page-texts');
    var labels = box ? JSON.parse(box.getAttribute('data-labels')) : {};
    var label = labels.editImage;
    if (!label) { // not allowed to use the dialog
        return;
    }

    function isBody(id) {
        return /^Inputfield_body(__\d+)?$/.test(id);
    }

    /** The dialog can only open images that belong to a page */
    function isEditable(img) {
        return /\/assets\/files\/[\d\/]+\/[^\/]+$/.test(img.getAttribute('src') || '') && !img.hasAttribute('data-cke-realelement');
    }

    var edited = null; // image whose dialog was opened, and its description

    /** Before the dialog opens. Images with twice the pixels stay sharp on phones: the dialog keeps that if they have the class "hidpi" */
    function prepare(img) {
        edited = {img: img, doc: img.ownerDocument, alt: img.alt};
        var width = parseInt(img.getAttribute('width'), 10);
        if (isEditable(img) && width && img.naturalWidth >= 2 * width - 2) {
            (img.closest('figure') || img).classList.add('hidpi');
        }
    }

    /**
     * @param {Object} access of the editor: frame() returns its iframe or null, open(img) opens the dialog
     * @return {Function} call it as soon as the editor has a new document
     */
    function addButtons(access) {
        var layer = document.createElement('div');
        layer.className = 'FnlImageButtons';
        var waiting = false;
        var seen = null;
        var observers = [];

        function update() {
            waiting = false;
            var frame = access.frame();
            var doc = frame && frame.contentDocument;
            var images = doc && doc.body ? Array.prototype.filter.call(doc.body.querySelectorAll('img'), isEditable) : [];
            if (frame && layer.parentNode !== frame.parentNode) {
                frame.parentNode.classList.add('FnlImageButtons__editor');
                frame.parentNode.appendChild(layer);
            }
            while (layer.children.length > images.length) {
                layer.removeChild(layer.lastChild);
            }
            // ProcessWire loses the description of an image when it is cropped
            if (edited && doc && doc.body && edited.doc === doc && !doc.body.contains(edited.img)) {
                images.filter(function (img) {
                    return !img.alt && /-cropx\d/.test(img.getAttribute('src'));
                }).slice(0, 1).forEach(function (img) {
                    img.setAttribute('alt', edited.alt);
                });
                edited = null;
            }
            images.forEach(function (img, index) {
                var button = layer.children[index];
                if (!button) {
                    button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'FnlImageButtons__button';
                    button.innerHTML = '<i class="fa fa-crop" aria-hidden="true"></i><span></span>';
                    button.lastChild.textContent = label;
                    button.title = label;
                    button.addEventListener('mousedown', function (event) {
                        event.preventDefault(); // the editor keeps the focus
                    });
                    button.addEventListener('click', function () {
                        prepare(button.fnlImage);
                        access.open(button.fnlImage);
                    });
                    layer.appendChild(button);
                }
                button.fnlImage = img;
                button.setAttribute('aria-label', label + (img.alt ? ': ' + img.alt : ''));
                var place = img.getBoundingClientRect();
                button.classList.toggle('FnlImageButtons__button--small', place.width < 170);
                // at the top of the image, also if its beginning is scrolled out of the editor
                var top = Math.min(Math.max(place.top, 0) + 8, place.bottom - button.offsetHeight - 8);
                button.style.top = frame.offsetTop + Math.max(top, place.top) + 'px';
                button.style.left = frame.offsetLeft + place.left + 8 + 'px';
            });
        }

        function later() {
            if (!waiting) {
                waiting = true;
                window.requestAnimationFrame(update);
            }
        }

        window.addEventListener('resize', later);

        return function () {
            var frame = access.frame();
            var doc = frame && frame.contentDocument;
            if (doc && doc.body && doc.body !== seen) { // the editor can write a new body into the same document
                seen = doc.body;
                observers.forEach(function (observer) {
                    observer.disconnect();
                });
                observers = [new MutationObserver(later), new ResizeObserver(later)];
                observers[0].observe(doc.body, {childList: true, subtree: true, attributes: true, characterData: true});
                observers[1].observe(doc.body);
                observers[1].observe(frame); // also as soon as the tab of a language is opened
                frame.contentWindow.addEventListener('scroll', later);
                doc.addEventListener('load', later, true); // of the images
            }
            later();
        };
    }

    // ---------------------------------------------------------------- CKEditor

    function watchCk(editor) {
        if (!isBody(editor.name) || !editor.commands.pwimage || editor.readOnly) {
            return;
        }
        var refresh = addButtons({
            frame: function () {
                var frame = editor.mode === 'wysiwyg' && editor.window && editor.window.getFrame();
                return frame ? frame.$ : null;
            },
            open: function (img) {
                editor.focus();
                editor.getSelection().selectElement(new CKEDITOR.dom.element(img));
                editor.execCommand('pwimage');
            }
        });
        editor.on('contentDom', refresh);
        editor.on('mode', refresh);
        editor.on('doubleclick', function (event) {
            if (event.data.element.is('img')) {
                prepare(event.data.element.$);
            }
        }, null, null, 1); // before the dialog opens
        editor.on('beforeCommandExec', function (event) {
            var element = event.data.name === 'pwimage' && editor.getSelection() && editor.getSelection().getSelectedElement();
            if (element && element.is('img')) {
                prepare(element.$);
            }
        });
        refresh();
    }
    if (window.CKEDITOR) {
        CKEDITOR.on('instanceReady', function (event) {
            watchCk(event.editor);
        });
        $.each(CKEDITOR.instances, function (id, editor) {
            if (editor.status === 'ready') {
                watchCk(editor);
            }
        });
    }

    // ---------------------------------------------------------------- TinyMCE

    var requested = false;

    /** ProcessWire loads the image dialog of TinyMCE only in the page editor */
    function loadDialog() {
        if (typeof window.pwTinyMCE_image !== 'function' && !requested && labels.tinyImage) {
            requested = true;
            $.getScript(labels.tinyImage);
        }
        return requested || typeof window.pwTinyMCE_image === 'function';
    }

    function watchTiny(editor) {
        if (!isBody(editor.id)) {
            return;
        }
        var start = function () {
            if (!editor.iframeElement || !loadDialog()) {
                return;
            }
            var open = function (img) {
                if (typeof window.pwTinyMCE_image === 'function') { // loaded
                    editor.focus();
                    editor.selection.select(img);
                    window.pwTinyMCE_image(editor);
                }
            };
            editor.on('dblclick', function (event) {
                if (event.target.nodeName === 'IMG' && isEditable(event.target)) {
                    prepare(event.target);
                    if (!editor.plugins.pwimage) {
                        open(event.target);
                    }
                }
            }, true); // before the dialog opens
            addButtons({
                frame: function () {
                    return editor.iframeElement;
                },
                open: open
            })();
        };
        if (editor.initialized) {
            start();
        } else {
            editor.on('init', start);
        }
    }
    if (window.tinymce) {
        tinymce.on('AddEditor', function (event) {
            watchTiny(event.editor);
        });
        tinymce.get().forEach(watchTiny);
    }
});

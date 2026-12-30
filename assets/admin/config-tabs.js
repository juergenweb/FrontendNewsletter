/**
 * Module configuration of FrontendNewsletter: the groups of settings as tabs (WireTabs of ProcessWire), as in
 * FrontendPrizeDraw. A tab with an error is marked and opened, after saving the last open tab is shown again.
 */
$(function () {
    var $tabs = $('.FnlCfgTab');
    if (!$tabs.length || typeof $.fn.WireTabs !== 'function') {
        $tabs.show();
        return; // all groups stay below each other
    }
    var $form = $tabs.first().closest('form');
    $form.WireTabs({items: $tabs, id: 'FnlCfgTabs', rememberTabs: 0});
    // ProcessWire puts the list at the top of the form: it belongs below "Module Information"
    $('<li class="FnlCfgTabsWrap"></li>').insertBefore($tabs.first()).append($('#FnlCfgTabs').addClass('FnlSegmented'));
    $tabs.each(function () {
        var $link = $('#_' + this.id);
        var title = $link.text().trim();
        var icon = /\bFnlCfgTabIcon-([a-z-]+)/.exec(this.className);
        // the name in its own element: on narrow screens the other tabs only show their icon
        $link.empty().attr('title', title).append(
            $('<i class="fa fa-fw" aria-hidden="true"></i>').addClass(icon ? 'fa-' + icon[1] : ''),
            $('<span class="FnlCfgTabLabel"></span>').text(title)
        );
    });

    /** Mark the tab of a field and open collapsed fieldsets around the field */
    function markError(field) {
        if (typeof Inputfields !== 'undefined') {
            Inputfields.open($(field).closest('.Inputfield'));
        }
        return $('#_' + $(field).closest('.FnlCfgTab').attr('id')).addClass('FnlCfgTabError');
    }

    // errors after saving
    var $first = null;
    $tabs.find('.InputfieldStateError').each(function () {
        var $link = markError(this);
        $first = $first || $link;
    });
    if ($first) {
        window.setTimeout(function () { // after WireTabs has opened the remembered tab
            $first.trigger('click');
        }, 250);
    }

    // The browser refuses to send invalid values. On a closed tab nobody would see why nothing happens.
    var checking = false;
    $form[0].addEventListener('invalid', function (event) {
        if (!$(event.target).closest('.FnlCfgTab').length) {
            return;
        }
        var $link = markError(event.target);
        if (!checking) { // the browser shows its message at the first field
            checking = true;
            $link.trigger('click');
            window.setTimeout(function () {
                checking = false;
            }, 0);
        }
    }, true);
    $form.on('change', '.FnlCfgTab :input', function () {
        var $tab = $(this).closest('.FnlCfgTab');
        if (!$tab.find(':input').filter(function () { return this.willValidate && !this.validity.valid; }).length && !$tab.find('.InputfieldStateError').length) {
            $('#_' + $tab.attr('id')).removeClass('FnlCfgTabError');
        }
    });
});

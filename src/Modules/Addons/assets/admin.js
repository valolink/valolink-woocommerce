/* Product edit screen, Add-ons tab: add, remove and reorder groups. Field names carry the
 * group's index; a new group takes the next free one, and the saved order is the DOM order. */
jQuery(function ($) {
    var $panel = $('#vlwoo_addons_product_data');
    if (!$panel.length) {
        return;
    }
    var $groups = $panel.find('.vlwoo-groups');
    var next = $groups.children('.vlwoo-group').length;

    function modes() {
        $groups.find('.vlwoo-group').each(function () {
            $(this).find('.vlwoo-group-none').toggle($(this).find('.vlwoo-group-mode').val() === 'one');
        });
    }

    $panel.on('click', '.vlwoo-group-add', function () {
        $groups.append($('#tmpl-vlwoo-group').html().replace(/__i__/g, String(next++)));
        $(document.body).trigger('wc-enhanced-select-init');
        modes();
    });

    $panel.on('click', '.vlwoo-group-remove', function (event) {
        event.preventDefault();
        $(this).closest('.vlwoo-group').remove();
    });

    $panel.on('change', '.vlwoo-group-mode', modes);
    $panel.on('input', '.vlwoo-group-label', function () {
        $(this).closest('.vlwoo-group').find('.vlwoo-group__head strong').text(this.value);
    });

    if ($.fn.sortable) {
        $groups.sortable({ handle: '.vlwoo-group__head', axis: 'y', items: '> .vlwoo-group' });
    }
    modes();
});

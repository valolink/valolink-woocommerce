/* Product edit screen, Add-ons tab: add, remove and reorder groups, and pick each group's own
 * pictures of its choices. Field names carry the group's index; a new group takes the next
 * free one, and the saved order is the DOM order. */
jQuery(function ($) {
    var $panel = $('#vlwoo_addons_product_data');
    if (!$panel.length) {
        return;
    }
    var cfg = window.vlwooAddonsAdmin || { attributes: [], thumbs: {}, i18n: {} };
    var t = cfg.i18n;
    var $groups = $panel.find('.vlwoo-groups');
    var next = $groups.children('.vlwoo-group').length;

    function modes() {
        $groups.find('.vlwoo-group').each(function () {
            $(this).find('.vlwoo-group-none').toggle($(this).find('.vlwoo-group-mode').val() === 'one');
        });
    }

    /* Pictures. The hidden field holds what is saved: choice ("none" or an add-on id) → rules
     * [{when: {attribute slug: value}, image: attachment id}]. The picker edits one shape of
     * it: no condition, or one attribute with a picture per value. Rules set another way
     * (several attributes at once) are simplified to that when the group is edited here. */
    function read($group) {
        var stored = {};
        try {
            stored = JSON.parse($group.find('.vlwoo-group-images').val() || '{}') || {};
        } catch (e) {
            stored = {};
        }
        var state = { attr: '', cells: {} };
        Object.keys(stored).forEach(function (choice) {
            state.cells[choice] = {};
            (stored[choice] || []).forEach(function (rule) {
                var keys = Object.keys(rule.when || {});
                if (keys.length && !state.attr) {
                    state.attr = keys[0];
                }
                var value = keys.length ? rule.when[keys[0]] : '';
                if (!(value in state.cells[choice])) {
                    state.cells[choice][value] = rule.image;
                }
            });
        });
        return state;
    }

    function write($group, state) {
        var out = {};
        Object.keys(state.cells).forEach(function (choice) {
            var rules = [];
            Object.keys(state.cells[choice]).forEach(function (value) {
                var image = state.cells[choice][value];
                // Only what the chosen shape can show: one unconditional picture, or one per value.
                if (!image || (state.attr === '') !== (value === '')) {
                    return;
                }
                var rule = { when: {}, image: image };
                if (state.attr) {
                    rule.when[state.attr] = value;
                }
                rules.push(rule);
            });
            if (rules.length) {
                out[choice] = rules;
            }
        });
        $group.find('.vlwoo-group-images').val(JSON.stringify(out));
    }

    function choices($group) {
        var list = [];
        if ($group.find('.vlwoo-group-mode').val() === 'one') {
            list.push({ id: 'none', label: $group.find('.vlwoo-group-none-label').val() || t.none });
        }
        $group.find('select.wc-product-search option:selected').each(function () {
            list.push({ id: String(this.value), label: $(this).text() });
        });
        return list;
    }

    function pictures($group) {
        var $box = $group.find('.vlwoo-pics').empty();
        if ($group.find('.vlwoo-group-mode').val() === 'qty') {
            return;
        }
        var state = $group.data('vlwooPics') || read($group);
        if (state.attr && !cfg.attributes.some(function (a) { return a.slug === state.attr; })) {
            state.attr = '';
        }
        $group.data('vlwooPics', state);

        var $select = $('<select class="vlwoo-pics__attr">').append($('<option value="">').text(t.pictures + ': ' + t.same.toLowerCase()));
        cfg.attributes.forEach(function (a) {
            $select.append($('<option>').val(a.slug).text(t.pictures + ': ' + t.by.replace('%s', a.label).toLowerCase()));
        });
        $select.val(state.attr);
        if (cfg.attributes.length) {
            $box.append($select);
        } else {
            $box.append($('<strong>').text(t.pictures));
        }

        var attribute = cfg.attributes.filter(function (a) { return a.slug === state.attr; })[0];
        var columns = attribute ? attribute.options : [{ value: '', label: t.picture }];
        var $table = $('<table>');
        var $head = $('<tr>').append($('<th>').text(t.choice));
        columns.forEach(function (c) {
            $head.append($('<th>').text(c.label));
        });
        $table.append($('<thead>').append($head));

        var $body = $('<tbody>');
        choices($group).forEach(function (choice) {
            var $row = $('<tr>').append($('<th scope="row">').text(choice.label));
            columns.forEach(function (c) {
                var image = (state.cells[choice.id] || {})[c.value];
                var $pick = $('<button type="button" class="vlwoo-pic__pick">').attr('aria-label', t.choose + ': ' + choice.label + (c.value ? ', ' + c.label : ''))
                    .data({ choice: choice.id, value: c.value });
                var $cell = $('<span class="vlwoo-pic">').append($pick);
                if (image) {
                    $pick.addClass('has-image').append($('<img alt="">').attr('src', cfg.thumbs[image] || ''));
                    $cell.append($('<button type="button" class="vlwoo-pic__remove">').attr('aria-label', t.remove).text('×').data({ choice: choice.id, value: c.value }));
                } else {
                    $pick.text('+');
                }
                $row.append($('<td>').append($cell));
            });
            $body.append($row);
        });
        $box.append($table.append($body)).append($('<span class="description">').text(t.help));
    }

    function all() {
        $groups.find('.vlwoo-group').each(function () {
            pictures($(this));
        });
    }

    $panel.on('change', '.vlwoo-pics__attr', function () {
        var $group = $(this).closest('.vlwoo-group');
        var state = $group.data('vlwooPics');
        state.attr = this.value;
        write($group, state);
        pictures($group);
    });

    $panel.on('click', '.vlwoo-pic__pick', function () {
        var $button = $(this);
        var $group = $button.closest('.vlwoo-group');
        var frame = wp.media({ title: t.choose, library: { type: 'image' }, multiple: false });
        frame.on('select', function () {
            var picked = frame.state().get('selection').first().toJSON();
            var state = $group.data('vlwooPics');
            var choice = $button.data('choice');
            cfg.thumbs[picked.id] = (picked.sizes && (picked.sizes.thumbnail || picked.sizes.medium || picked.sizes.full) || picked).url;
            (state.cells[choice] = state.cells[choice] || {})[$button.data('value')] = picked.id;
            write($group, state);
            pictures($group);
        });
        frame.open();
    });

    $panel.on('click', '.vlwoo-pic__remove', function () {
        var $group = $(this).closest('.vlwoo-group');
        var state = $group.data('vlwooPics');
        delete (state.cells[$(this).data('choice')] || {})[$(this).data('value')];
        write($group, state);
        pictures($group);
    });

    $panel.on('click', '.vlwoo-group-add', function () {
        $groups.append($('#tmpl-vlwoo-group').html().replace(/__i__/g, String(next++)));
        $(document.body).trigger('wc-enhanced-select-init');
        modes();
        all();
    });

    $panel.on('click', '.vlwoo-group-remove', function (event) {
        event.preventDefault();
        $(this).closest('.vlwoo-group').remove();
    });

    $panel.on('change', '.vlwoo-group-mode', function () {
        modes();
        pictures($(this).closest('.vlwoo-group'));
    });
    $panel.on('change', 'select.wc-product-search', function () {
        pictures($(this).closest('.vlwoo-group'));
    });
    $panel.on('input', '.vlwoo-group-none-label', function () {
        pictures($(this).closest('.vlwoo-group'));
    });
    $panel.on('input', '.vlwoo-group-label', function () {
        $(this).closest('.vlwoo-group').find('.vlwoo-group__head strong').text(this.value);
    });

    if ($.fn.sortable) {
        $groups.sortable({ handle: '.vlwoo-group__head', axis: 'y', items: '> .vlwoo-group' });
    }
    modes();
    all();
});

/* Add-ons on the product page: the running total, and the variation dropdowns as buttons.
 * WooCommerce's own variation script keeps working underneath: the buttons only set the
 * hidden selects and read back what it leaves available. Its events are jQuery events. */
(function ($) {
    var cfg = window.vlwooAddons || {};

    function money(amount) {
        var p = cfg.price || {};
        var decimals = p.decimals == null ? 2 : p.decimals;
        var parts = Math.abs(amount).toFixed(decimals).split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, p.thousand == null ? ' ' : p.thousand);
        if (p.trim && parts[1] && /^0+$/.test(parts[1])) {
            parts.length = 1;
        }
        var number = (amount < 0 ? '-' : '') + parts.join(p.decimal || ',');
        return (p.format || '%2$s %1$s').replace('%1$s', p.symbol || '€').replace('%2$s', number);
    }

    function total(form, box, base) {
        var out = box.querySelector('.vlwoo-addons__total');
        if (!out) {
            return;
        }
        if (base == null) {
            out.hidden = true;
            return;
        }
        var qtyInput = form.querySelector('input.qty');
        var qty = Math.max(1, parseFloat(qtyInput && qtyInput.value) || 1);
        var linked = 0;
        var loose = 0;
        box.querySelectorAll('input[data-price]').forEach(function (input) {
            var price = parseFloat(input.dataset.price) || 0;
            if (input.type === 'number') {
                loose += price * Math.max(0, parseInt(input.value, 10) || 0);
            } else if (input.checked) {
                linked += price;
            }
        });
        out.querySelector('.vlwoo-addons__total-price').textContent = money((base + linked) * qty + loose);
        out.hidden = false;
    }

    function buttons(form) {
        var variations = $(form).data('product_variations');
        var pictured = cfg.pictures || [];
        var selects = Array.prototype.slice.call(form.querySelectorAll('table.variations select'));
        var groups = [];

        function picture(select, value) {
            if (!Array.isArray(variations)) {
                return null;
            }
            var name = select.name;
            var best = null;
            var bestScore = -1;
            variations.forEach(function (variation) {
                var own = variation.attributes[name];
                if (!variation.image || !variation.image.src || (own !== value && own !== '')) {
                    return;
                }
                var score = 0;
                selects.forEach(function (other) {
                    if (other !== select && other.value !== '' && variation.attributes[other.name] === other.value) {
                        score++;
                    }
                });
                if (score > bestScore) {
                    best = variation.image;
                    bestScore = score;
                }
            });
            return best;
        }

        function refresh() {
            groups.forEach(function (group) {
                var available = {};
                Array.prototype.forEach.call(group.select.options, function (option) {
                    if (!option.disabled) {
                        available[option.value] = true;
                    }
                });
                group.items.forEach(function (item) {
                    item.button.setAttribute('aria-pressed', group.select.value === item.value ? 'true' : 'false');
                    item.button.classList.toggle('is-unavailable', !available[item.value]);
                    if (item.img) {
                        var image = picture(group.select, item.value);
                        if (image && item.img.getAttribute('src') !== image.src) {
                            item.img.src = image.src;
                            item.img.alt = image.alt || '';
                        }
                        item.img.hidden = !image;
                    }
                });
            });
        }

        selects.forEach(function (select) {
            var wrap = document.createElement('div');
            var withPictures = pictured.indexOf(select.name) !== -1;
            wrap.className = 'vlwoo-choices' + (withPictures ? ' vlwoo-choices--pictures' : '');
            wrap.setAttribute('role', 'group');
            var label = form.querySelector('label[for="' + select.id + '"]');
            if (label) {
                wrap.setAttribute('aria-label', label.textContent);
            }

            var items = [];
            Array.prototype.forEach.call(select.options, function (option) {
                if (option.value === '') {
                    return;
                }
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'vlwoo-choices__choice';
                var img = null;
                if (withPictures) {
                    img = document.createElement('img');
                    img.className = 'vlwoo-choices__image';
                    img.loading = 'lazy';
                    img.hidden = true;
                    button.appendChild(img);
                }
                var text = document.createElement('span');
                text.className = 'vlwoo-choices__label';
                text.textContent = option.textContent;
                button.appendChild(text);

                var value = option.value;
                button.addEventListener('click', function () {
                    if (button.classList.contains('is-unavailable')) {
                        // Not sold with the other choices as they stand: start over from this one.
                        selects.forEach(function (other) {
                            if (other !== select && other.value !== '') {
                                other.value = '';
                                $(other).trigger('change');
                            }
                        });
                    }
                    select.value = value;
                    $(select).trigger('change');
                });
                wrap.appendChild(button);
                items.push({ value: value, button: button, img: img });
            });

            select.classList.add('vlwoo-choices__select');
            select.parentNode.insertBefore(wrap, select.nextSibling);
            groups.push({ select: select, items: items });
        });

        form.classList.add('vlwoo-has-choices');
        $(form).on('woocommerce_update_variation_values change reset_data', function () {
            window.setTimeout(refresh, 0);
        });
        refresh();
    }

    /* Pictured choices: the card's picture follows the variation choices (the same system in
     * the left- or right-handed tub), and choosing one shows its picture in the gallery.
     * Choosing an unpictured one hands the gallery back to another chosen picture, or to the
     * variation's own image. */
    function pictures(form, box) {
        var options = Array.prototype.slice.call(box.querySelectorAll('.vlwoo-addons__option[data-images]'));
        if (!options.length) {
            return;
        }
        var selects = Array.prototype.slice.call(form.querySelectorAll('table.variations select'));

        function pick(option) {
            var rules = option.vlwooImages || (option.vlwooImages = JSON.parse(option.dataset.images));
            for (var i = 0; i < rules.length; i++) {
                var when = rules[i].when || {};
                var ok = Object.keys(when).every(function (name) {
                    var select = selects.filter(function (s) { return s.name === name; })[0];
                    return !select || select.value === '' || select.value === when[name];
                });
                if (ok) {
                    return rules[i];
                }
            }
            return rules[0];
        }

        function refresh() {
            options.forEach(function (option) {
                var img = option.querySelector('.vlwoo-addons__image');
                var rule = pick(option);
                var src = rule.image.thumb_src || rule.image.src;
                if (img && img.getAttribute('src') !== src) {
                    img.src = src;
                    img.alt = rule.image.alt || '';
                }
            });
        }

        function show(input) {
            if (!input.checked || !$.fn.wc_variations_image_update) {
                return;
            }
            var option = input.closest('.vlwoo-addons__option');
            if (!option || !option.dataset.images) {
                // Back to the last pictured choice still chosen elsewhere, if any.
                option = options.filter(function (other) {
                    var chosen = other.querySelector('input');
                    return chosen && chosen.checked;
                }).pop();
            }
            if (option) {
                var rule = pick(option);
                $(form).wc_variations_image_update({ image: rule.image, image_id: rule.image_id });
            } else if (form.classList.contains('variations_form')) {
                $(form).trigger('check_variations');
            } else {
                $(form).wc_variations_image_update(false);
                // A picture that is also in the gallery was shown by sliding to it.
                $(form).closest('.product').find('.flex-control-nav li:first-child img').trigger('click');
            }
        }

        $(box).on('change', 'input[type="radio"], input[type="checkbox"]', function () {
            show(this);
        });
        $(form).on('woocommerce_update_variation_values', function () {
            window.setTimeout(refresh, 0);
        });
        selects.forEach(function (select) {
            select.addEventListener('change', function () { window.setTimeout(refresh, 0); });
        });
        refresh();
    }

    /* Quantity add-ons: an "Add" button until there is one, then − n +. */
    function steppers(box) {
        box.querySelectorAll('.vlwoo-addons__stepper').forEach(function (stepper) {
            var input = stepper.querySelector('.vlwoo-addons__qty');
            var add = stepper.querySelector('.vlwoo-addons__add');
            var minus = stepper.querySelector('.vlwoo-addons__minus');
            var plus = stepper.querySelector('.vlwoo-addons__plus');
            var max = parseInt(input.max, 10) || 99;

            function count() {
                return Math.max(0, parseInt(input.value, 10) || 0);
            }
            function draw() {
                var none = count() === 0;
                add.hidden = !none;
                minus.hidden = plus.hidden = input.hidden = none;
                stepper.closest('.vlwoo-addons__option').classList.toggle('is-chosen', !none);
            }
            function set(value, focus) {
                input.value = String(Math.min(max, Math.max(0, value)));
                draw();
                $(input).trigger('change');
                if (focus) {
                    (count() === 0 ? add : focus).focus();
                }
            }

            // The row is a label, so a click anywhere on it lands here: one, if there is none yet.
            add.addEventListener('click', function () {
                if (count() === 0) {
                    set(1, plus);
                }
            });
            minus.addEventListener('click', function () { set(count() - 1, minus); });
            plus.addEventListener('click', function () { set(count() + 1, plus); });
            input.addEventListener('change', draw);
            stepper.classList.add('is-enhanced');
            draw();
        });
    }

    $(function () {
        document.querySelectorAll('form.cart').forEach(function (form) {
            if (cfg.buttons && form.classList.contains('variations_form')) {
                buttons(form);
            }

            var box = form.querySelector('.vlwoo-addons');
            if (!box) {
                return;
            }
            pictures(form, box);
            steppers(box);
            var base = box.dataset.base === '' ? null : parseFloat(box.dataset.base);
            var update = function () { total(form, box, base); };

            $(form)
                .on('found_variation', function (event, variation) {
                    base = parseFloat(variation.display_price);
                    update();
                })
                .on('reset_data hide_variation', function () {
                    if (form.classList.contains('variations_form')) {
                        base = null;
                        update();
                    }
                })
                .on('change input', 'input', update);
            update();
            // WooCommerce may have matched the default variation before these handlers existed.
            if (form.classList.contains('variations_form')) {
                $(form).trigger('check_variations');
            }
        });
    });
})(jQuery);

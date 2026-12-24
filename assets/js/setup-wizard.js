/* Rank Bix SEO setup wizard: image pickers, sections shown by a checkbox, and the copy button. */
(function () {
    'use strict';
    var cfg = window.rankbixSeoSetup || {};

    // Image fields: [data-rbs-image] holds a hidden attachment ID, a preview and Choose / Remove buttons.
    document.addEventListener('click', function (e) {
        var choose = e.target.closest('[data-rbs-image-choose]');
        var remove = e.target.closest('[data-rbs-image-remove]');
        if (!choose && !remove) return;
        var field = (choose || remove).closest('[data-rbs-image]');
        if (!field) return;
        var input = field.querySelector('input[type="hidden"]');
        var thumb = field.querySelector('.rbs-wizard-thumb');
        var removeBtn = field.querySelector('[data-rbs-image-remove]');
        e.preventDefault();

        if (remove) {
            input.value = '';
            thumb.innerHTML = '';
            removeBtn.hidden = true;
            return;
        }
        if (!window.wp || !wp.media) return;
        var frame = wp.media({ title: cfg.choose, button: { text: cfg.use }, library: { type: 'image' }, multiple: false });
        frame.on('select', function () {
            var img = frame.state().get('selection').first().toJSON();
            var size = (img.sizes && (img.sizes.medium || img.sizes.thumbnail)) || img;
            input.value = img.id;
            thumb.innerHTML = '';
            var el = document.createElement('img');
            el.src = size.url;
            el.alt = '';
            thumb.appendChild(el);
            removeBtn.hidden = false;
        });
        frame.open();
    });

    // A checkbox with data-rbs-reveal="id" shows or hides that section.
    document.addEventListener('change', function (e) {
        var box = e.target.closest('[data-rbs-reveal]');
        if (!box) return;
        var target = document.getElementById(box.getAttribute('data-rbs-reveal'));
        if (target) target.hidden = !box.checked;
    });

    // Copy button on the last step.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-rbs-copy]');
        if (!btn) return;
        e.preventDefault();
        var text = btn.getAttribute('data-rbs-copy');
        var done = function () {
            var label = btn.textContent;
            btn.textContent = cfg.copied || label;
            setTimeout(function () { btn.textContent = label; }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, function () {});
        } else {
            var input = btn.parentNode.querySelector('input');
            if (input) { input.select(); document.execCommand('copy'); done(); }
        }
    });
})();

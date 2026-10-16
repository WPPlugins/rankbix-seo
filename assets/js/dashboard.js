/* Rank Bix SEO - dashboard: the score ring fills and counts up once on load. Skipped when the
   user's system asks for reduced motion; the ring is already correct without this script. */
(function () {
    var ring = document.querySelector('.rbs-ring-fill[data-rbs-offset]');
    var num  = document.querySelector('.rbs-ring-num[data-rbs-count]');
    if (!ring || !num || num.getAttribute('data-rbs-count') === '') return;
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    var target = parseInt(num.getAttribute('data-rbs-count'), 10) || 0;
    var full   = ring.getAttribute('stroke-dasharray');
    var end    = ring.getAttribute('data-rbs-offset');

    ring.style.transition = 'none';
    ring.style.strokeDashoffset = full;
    num.textContent = '0';
    ring.getBoundingClientRect(); // apply the start position before animating

    requestAnimationFrame(function () {
        ring.style.transition = '';
        ring.style.strokeDashoffset = end;
        var t0 = performance.now();
        (function step(t) {
            var k = Math.min(1, (t - t0) / 900), e = 1 - Math.pow(1 - k, 3);
            num.textContent = Math.round(target * e);
            if (k < 1) requestAnimationFrame(step);
        })(t0);
    });
})();

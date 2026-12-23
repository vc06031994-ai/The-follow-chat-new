(function () {
    'use strict';

    var STORAGE_KEY = 'tfp_dashboard_sidebar_collapsed';
    var initialized = false;

    function isMobile() {
        return window.matchMedia('(max-width: 991px)').matches;
    }

    function initDashboardSidebar() {
        if (initialized) return;

        var root = document.querySelector('[data-tfp-dashboard]');
        if (!root) return;

        initialized = true;

        var overlay = root.querySelector('[data-tfp-sidebar-overlay]');

        // Restore the saved desktop state before enabling user interaction.
        try {
            if (!isMobile() && window.localStorage.getItem(STORAGE_KEY) === '1') {
                root.classList.add('is-sidebar-collapsed');
            }
        } catch (e) {}

        // Remove the temporary pre-paint class only after the real state
        // has been applied. This also allows the sidebar to expand again.
        document.documentElement.classList.remove('tfp-sidebar-pre-collapsed');

        // Delegated click handling works even when this script is loaded
        // after DOMContentLoaded or when sidebar markup is refreshed.
        document.addEventListener('click', function (event) {
            var toggle = event.target.closest('[data-tfp-sidebar-toggle]');
            if (!toggle || !root.contains(toggle)) return;

            event.preventDefault();

            if (isMobile()) {
                root.classList.toggle('is-sidebar-open');
                return;
            }

            root.classList.toggle('is-sidebar-collapsed');

            try {
                window.localStorage.setItem(
                    STORAGE_KEY,
                    root.classList.contains('is-sidebar-collapsed') ? '1' : '0'
                );
            } catch (e) {}
        });

        if (overlay) {
            overlay.addEventListener('click', function () {
                root.classList.remove('is-sidebar-open');
            });
        }

        window.addEventListener('resize', function () {
            if (!isMobile()) root.classList.remove('is-sidebar-open');
        });
    }

    // Initialize correctly whether the script loads before or after the
    // browser's DOMContentLoaded event.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDashboardSidebar, { once: true });
    } else {
        initDashboardSidebar();
    }
})();
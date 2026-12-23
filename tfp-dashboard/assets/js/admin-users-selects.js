/* TFP Admin Users — SelectWoo filters for User Overview, System Health and User Activity. */
(function ($) {
    'use strict';

    function initializeUserFilterSelects() {
        if (!$ || !$.fn || !$.fn.selectWoo) {
            return;
        }

        var filterForms = document.querySelectorAll(
            '.tfp-admin-users-filters, .tfp-admin-system-health-filters'
        );

        if (!filterForms.length) {
            return;
        }

        $(filterForms).find('select').each(function () {
            var select = this;
            var $select = $(select);
            var isActivityFilter = $select.closest('.tfp-admin-activity-filters').length > 0;

            // Activity filters always get the no-search TFP dropdown. Rebuild any
            // earlier SelectWoo instance so there cannot be two menus/arrows.
            if ($select.hasClass('select2-hidden-accessible')) {
                if (!isActivityFilter) {
                    return;
                }

                try {
                    $select.selectWoo('destroy');
                } catch (error) {
                    // A stale initialization marker should not block the
                    // current page's dropdown from being initialized cleanly.
                    $select.removeClass('select2-hidden-accessible');
                    $select.removeAttr('aria-hidden');
                    $select.removeData('select2');
                }
            }

            $select.selectWoo({
                width: '100%',
                minimumResultsForSearch: isActivityFilter ? Infinity : 0,
                dropdownAutoWidth: false,
                dropdownCssClass: isActivityFilter
                    ? 'tfp-admin-users-select-dropdown tfp-admin-activity-select-dropdown'
                    : 'tfp-admin-users-select-dropdown'
            });
        });
    }

    // Footer scripts can run after DOMContentLoaded when optimization plugins
    // defer or delay execution. Support both document states explicitly.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeUserFilterSelects, { once: true });
    } else {
        initializeUserFilterSelects();
    }
})(window.jQuery);

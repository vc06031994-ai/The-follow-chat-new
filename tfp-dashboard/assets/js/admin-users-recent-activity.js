(function () {
    'use strict';

    function makeElement(tagName, className, text) {
        var element = document.createElement(tagName);
        if (className) {
            element.className = className;
        }
        if (typeof text === 'string') {
            element.textContent = text;
        }
        return element;
    }

    function makeArrowIcon() {
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 16 16');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');

        var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', 'M8 13V3M4 7l4-4 4 4');
        path.setAttribute('fill', 'none');
        path.setAttribute('stroke', 'currentColor');
        path.setAttribute('stroke-width', '2');
        path.setAttribute('stroke-linecap', 'round');
        path.setAttribute('stroke-linejoin', 'round');
        svg.appendChild(path);
        return svg;
    }

    function makeTrendIcon(direction) {
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 16 16');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');

        var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute(
            'd',
            direction === 'down' ? 'M8 3v10M4 9l4 4 4-4' : 'M8 13V3M4 7l4-4 4 4'
        );
        path.setAttribute('fill', 'none');
        path.setAttribute('stroke', 'currentColor');
        path.setAttribute('stroke-width', '2');
        path.setAttribute('stroke-linecap', 'round');
        path.setAttribute('stroke-linejoin', 'round');
        svg.appendChild(path);
        return svg;
    }

    function updateTrendElement(container, metrics, prefix) {
        var trend = container.querySelector('.tfp-admin-stat-trend');
        if (!trend) {
            trend = makeElement('span', 'tfp-admin-stat-trend');
            container.appendChild(trend);
        }

        var available = prefix === 'total'
            ? metrics.total_growth_percent !== null &&
                typeof metrics.total_growth_percent !== 'undefined'
            : metrics.active_trend_available === true &&
                metrics.active_growth_percent !== null &&
                typeof metrics.active_growth_percent !== 'undefined';

        var direction = prefix === 'total'
            ? (metrics.total_trend_direction || 'flat')
            : (metrics.active_trend_direction || 'flat');

        trend.className = 'tfp-admin-stat-trend is-' + (available ? direction : 'flat');
        trend.replaceChildren();

        if (available) {
            var percent = Math.abs(Number(
                prefix === 'total' ? metrics.total_growth_percent : metrics.active_growth_percent
            ));
            if (direction === 'up' || direction === 'down') {
                trend.appendChild(makeTrendIcon(direction));
            }
            trend.appendChild(makeElement('span', '', percent.toLocaleString(undefined, {
                minimumFractionDigits: 1,
                maximumFractionDigits: 1
            }) + '%'));

            if (prefix === 'total') {
                trend.title =
                    Number(metrics.new_users_30d || 0) + ' accounts created and ' +
                    Number(metrics.deleted_users_30d || 0) + ' deleted in the last 30 days. Net change: ' +
                    Number(metrics.net_user_change_30d || 0) + ' users.';
            } else {
                trend.title = 'Compared with the 30-day active-user rate recorded on ' +
                    String(metrics.active_baseline_date || '') + '.';
            }
            trend.setAttribute('aria-label', direction + ' ' + percent.toFixed(1) +
                '% compared with the previous 30-day period');
        } else {
            trend.appendChild(makeElement('span', '', 'Baseline pending'));
            trend.title = prefix === 'active'
                ? 'The previous 30-day active-user baseline is not yet available. A daily baseline is now being recorded.'
                : 'A complete previous-period account history is not available.';
            trend.setAttribute('aria-label', 'Previous-period percentage is not available yet');
        }
    }

    function renderUserMetrics(metrics) {
        if (!metrics) {
            return;
        }

        var stats = document.querySelectorAll(
            '.tfp-admin-users-home-content .tfp-admin-users-home-stats .tfp-admin-stat-card'
        );

        if (stats.length < 2) {
            return;
        }

        var totalCard = stats[0];
        var totalValue = totalCard.querySelector('.tfp-admin-stat-value');
        var totalNumber = totalValue ? totalValue.querySelector('strong') : null;

        if (totalValue && totalNumber) {
            totalNumber.textContent = Number(metrics.total_users || 0).toLocaleString();
            updateTrendElement(totalValue, metrics, 'total');
        }

        var activeCard = stats[1];
        var activeValue = activeCard.querySelector('.tfp-admin-stat-value strong');
        var activeValueContainer = activeCard.querySelector('.tfp-admin-stat-value');

        if (activeValue) {
            activeValue.textContent = Number(metrics.active_user_percent || 0).toLocaleString(undefined, {
                maximumFractionDigits: 1
            }) + '%';
        }
        if (activeValueContainer) {
            updateTrendElement(activeValueContainer, metrics, 'active');
        }

        var activeDescription = activeCard.querySelector('p');
        if (activeDescription) {
            activeDescription.textContent =
                Number(metrics.active_users_30d || 0).toLocaleString() +
                ' of ' +
                Number(metrics.total_users || 0).toLocaleString() +
                ' users · last 30 days';
        }
    }

    function renderActivityCard(card, payload) {
        if (!card || !payload || !Array.isArray(payload.rows)) {
            return;
        }

        var heading = card.querySelector('.tfp-admin-panel-heading h2');
        var headingLinks = card.querySelectorAll('.tfp-admin-panel-heading a');
        var list = card.querySelector('.tfp-admin-activity-list');

        if (!heading || !list || !headingLinks.length) {
            return;
        }

        heading.textContent = 'Recent User Activity';

        var viewAll = headingLinks[headingLinks.length - 1];
        viewAll.textContent = 'View All';
        viewAll.href = payload.view_all_url || viewAll.href;

        for (var i = 0; i < headingLinks.length - 1; i += 1) {
            headingLinks[i].remove();
        }

        var fragment = document.createDocumentFragment();
        var tableHead = makeElement('div', 'tfp-admin-activity-feed-head');
        tableHead.appendChild(makeElement('span', '', 'Event Name'));
        tableHead.appendChild(makeElement('span', '', 'Cohort / Course / Week'));
        tableHead.appendChild(makeElement('span', '', ''));
        fragment.appendChild(tableHead);

        if (!payload.rows.length) {
            fragment.appendChild(
                makeElement(
                    'p',
                    'tfp-admin-users-empty',
                    'No recorded user activity yet. New events will appear here as users interact with the site.'
                )
            );
        } else {
            payload.rows.forEach(function (item) {
                var row = makeElement('a', 'tfp-admin-activity-row tfp-admin-users-activity-event-row');
                row.href = item.url || payload.view_all_url || '#';
                row.title = [item.event_label, item.context].filter(Boolean).join(' — ');

                var primary = makeElement('span', 'tfp-admin-activity-col1');
                primary.appendChild(makeElement('strong', '', item.event_label || 'User activity'));
                primary.appendChild(makeElement('time', '', item.created_label || ''));

                var secondary = makeElement('span', 'tfp-admin-activity-col2');
                secondary.appendChild(makeElement('span', '', item.context || item.event_type || 'Activity'));
                secondary.appendChild(
                    makeElement(
                        'small',
                        '',
                        [item.display_name, item.source].filter(Boolean).join(' · ')
                    )
                );

                row.appendChild(primary);
                row.appendChild(secondary);
                row.appendChild(makeElement('i', 'tfp-admin-chevron', '›'));
                fragment.appendChild(row);
            });
        }

        list.replaceChildren(fragment);
        card.classList.add('tfp-admin-users-activity-loaded');
    }

    function init() {
        var config = window.tfpAdminRecentUserActivity;
        if (!config || !config.ajaxUrl || !window.fetch || !window.URLSearchParams) {
            return;
        }

        window.fetch(config.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: new window.URLSearchParams({
                action: 'tfp_users_recent_activity',
                nonce: config.nonce || ''
            }).toString()
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('Users dashboard data request failed.');
            }
            return response.json();
        }).then(function (result) {
            if (!result || result.success !== true || !result.data) {
                throw new Error('Users dashboard data response was not successful.');
            }

            renderUserMetrics(result.data.metrics);
            renderActivityCard(
                document.querySelector('.tfp-admin-users-home .tfp-admin-users-activity'),
                result.data
            );
        }).catch(function () {
            // Fail safe: the original server-rendered dashboard remains visible.
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
}());
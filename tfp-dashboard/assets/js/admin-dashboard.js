/* TFP Admin Dashboard interactions */
document.addEventListener('DOMContentLoaded', function () {
    // Prevent duplicate Payouts return links if a cached/template fragment outputs the action twice.
    var payoutBackLinks = document.querySelectorAll('.tfp-payments-page-heading .tfp-payouts-back-top');
    payoutBackLinks.forEach(function (link, index) {
        if (index > 0) link.remove();
    });
    var app = document.querySelector('.tfp-admin-app');
    if (app) {
        var main = app.querySelector('.tfp-admin-main');
        var mobileBar = main ? main.querySelector('.tfp-admin-mobilebar') : null;

        // Add the shared mobile menu bar on Admin subpages that do not render one.
        if (main && !mobileBar) {
            mobileBar = document.createElement('div');
            mobileBar.className = 'tfp-admin-mobilebar';
            main.insertBefore(mobileBar, main.firstChild);
        }

        if (mobileBar) {
            // Keep the Admin Console label visible beside the shared mobile menu icon.
            var mobileLabel = mobileBar.querySelector('.tfp-admin-mobilebar-label');
            if (!mobileLabel) {
                mobileLabel = document.createElement('span');
                mobileLabel.className = 'tfp-admin-mobilebar-label';
                mobileLabel.textContent = 'Admin Console';
                mobileBar.appendChild(mobileLabel);
            }

            var mobileToggle = mobileBar.querySelector('[data-tfp-admin-toggle]');
            if (!mobileToggle) {
                mobileToggle = document.createElement('button');
                mobileToggle.type = 'button';
                mobileToggle.setAttribute('data-tfp-admin-toggle', '');
                mobileBar.insertBefore(mobileToggle, mobileBar.firstChild);
            }

            // Normalize the icon and accessibility attributes on every Admin subpage.
            mobileToggle.className = 'tfp-admin-mobilebar-toggle';
            mobileToggle.setAttribute('aria-controls', 'tfp-admin-sidebar');
            mobileToggle.setAttribute('aria-expanded', 'false');
            mobileToggle.setAttribute('aria-label', 'Open admin menu');
            mobileToggle.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true"><rect x="2.25" y="2.25" width="13.5" height="13.5" rx="1.4" stroke="currentColor" stroke-width="1.8"/><path d="M7 2.8V15.2" stroke="currentColor" stroke-width="1.8"/></svg>';
        }

        // Desktop sidebar collapse and mobile off-canvas navigation.
        app.querySelectorAll('[data-tfp-admin-toggle]').forEach(function (button) {
            if (button.dataset.tfpToggleBound === '1') return;
            button.dataset.tfpToggleBound = '1';
            button.addEventListener('click', function () {
                if (window.matchMedia('(max-width: 991px)').matches) {
                    var isOpen = app.classList.toggle('is-menu-open');
                    app.querySelectorAll('.tfp-admin-mobilebar-toggle').forEach(function (toggle) {
                        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                        toggle.setAttribute('aria-label', isOpen ? 'Close admin menu' : 'Open admin menu');
                    });
                } else {
                    document.body.classList.toggle('tfp-admin-sidebar-is-collapsed');
                }
            });
        });

        // Close the mobile navigation when the backdrop is selected.
        app.addEventListener('click', function (event) {
            if (app.classList.contains('is-menu-open') && event.target === app) {
                app.classList.remove('is-menu-open');
                app.querySelectorAll('.tfp-admin-mobilebar-toggle').forEach(function (toggle) {
                    toggle.setAttribute('aria-expanded', 'false');
                    toggle.setAttribute('aria-label', 'Open admin menu');
                });
            }
        });

        // Close the off-canvas navigation after selecting a destination.
        app.querySelectorAll('.tfp-admin-nav-link').forEach(function (navLink) {
            navLink.addEventListener('click', function () {
                app.classList.remove('is-menu-open');
                app.querySelectorAll('.tfp-admin-mobilebar-toggle').forEach(function (toggle) {
                    toggle.setAttribute('aria-expanded', 'false');
                    toggle.setAttribute('aria-label', 'Open admin menu');
                });
            });
        });
    }

    // Apply role, status and system filters immediately after selection.
    var filters = document.querySelector('.tfp-admin-users-filters');
    if (filters) {
        filters.querySelectorAll('select').forEach(function (select) {
            select.addEventListener('change', function () {
                filters.submit();
            });
        });
    }
});

/* Course Editor: submit the active reading form from the page-level Save button. */
document.addEventListener('click', function (event) {
    var saveTrigger = event.target.closest('[data-tfp-editor-save-trigger]');
    if (saveTrigger) {
        var readingForm = document.querySelector('.tfp-editor-reading-form');
        if (readingForm) {
            readingForm.requestSubmit();
        }
    }

    var moveTrigger = event.target.closest('[data-tfp-editor-move-toggle]');
    if (moveTrigger) {
        var moveRow = document.querySelector('.tfp-editor-move-row');
        if (moveRow) {
            moveRow.hidden = !moveRow.hidden;
        }
    }
});

/* Course Setup: keep the first three lessons visible, then scroll inside the list. */
document.addEventListener('DOMContentLoaded', function () {
    function sizeCourseLessonLists() {
        document.querySelectorAll('.tfp-course-setup-lesson-list').forEach(function (list) {
            var lessons = list.querySelectorAll(':scope > .tfp-course-setup-lesson');

            if (lessons.length <= 3) {
                list.classList.remove('is-scrollable');
                list.style.maxHeight = '';
                return;
            }

            // Reserve the scrollbar gutter before measuring so the third card
            // is fully visible when the list first becomes scrollable.
            list.classList.add('is-scrollable');
            list.style.maxHeight = 'none';

            var listTop = list.getBoundingClientRect().top;
            var thirdLessonBottom = lessons[2].getBoundingClientRect().bottom;
            var visibleHeight = Math.ceil(thirdLessonBottom - listTop);

            list.style.maxHeight = Math.max(visibleHeight, 240) + 'px';
        });
    }

    sizeCourseLessonLists();
    window.addEventListener('load', sizeCourseLessonLists);
    window.addEventListener('resize', sizeCourseLessonLists, { passive: true });

    // A fixed, accessible Back to Top control is shared by the admin console.
    if (!document.querySelector('.tfp-admin-app') || document.querySelector('.tfp-admin-back-to-top')) {
        return;
    }

    var backToTop = document.createElement('button');
    backToTop.type = 'button';
    backToTop.className = 'tfp-admin-back-to-top';
    backToTop.setAttribute('aria-label', 'Back to top');
    backToTop.setAttribute('title', 'Back to top');
    backToTop.setAttribute('aria-hidden', 'true');
    backToTop.tabIndex = -1;
    backToTop.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5"/><path d="m5 12 7-7 7 7"/></svg><span class="screen-reader-text">Back to top</span>';
    document.body.appendChild(backToTop);

    function updateBackToTopVisibility() {
        var scrollPosition = window.pageYOffset || document.documentElement.scrollTop || document.body.scrollTop || 0;
        var shouldShow = scrollPosition > 320;
        backToTop.classList.toggle('is-visible', shouldShow);
        backToTop.setAttribute('aria-hidden', shouldShow ? 'false' : 'true');
        backToTop.tabIndex = shouldShow ? 0 : -1;
    }

    window.addEventListener('scroll', updateBackToTopVisibility, { passive: true });
    updateBackToTopVisibility();

    backToTop.addEventListener('click', function () {
        var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({
            top: 0,
            behavior: reduceMotion ? 'auto' : 'smooth'
        });
    });
});

(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        if (typeof tfpWeekSettings === 'undefined') return;

        // Locked next-step buttons can become unlocked dynamically (for example
        // immediately after Homework submission). Do not permanently block the
        // click handler based on the state that existed on initial page load.
        document.querySelectorAll('.tfp-dash-btn.is-disabled[aria-disabled="true"]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                var isStillDisabled =
                    button.getAttribute('aria-disabled') === 'true' ||
                    button.classList.contains('is-disabled');

                if (isStillDisabled) {
                    event.preventDefault();
                    event.stopPropagation();
                }
            });
        });

        var video = document.querySelector('[data-tfp-week-video]');
        var bunnyFrame = document.querySelector('[data-tfp-week-bunny-video]');
        var activeVideo = video || bunnyFrame;
        var markedComplete = false;

        function markVideoComplete() {
            if (markedComplete || !activeVideo) return;
            markedComplete = true;

            var body = new URLSearchParams({
                action: 'tfp_week_mark_step_complete',
                tfp_week_nonce: tfpWeekSettings.nonce,
                lesson_id: activeVideo.dataset.lessonId,
                step: 'video',
            });

            fetch(tfpWeekSettings.ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
            })
                .then(function (res) { return res.json(); })
                .then(function (res) {
                    if (!res.success) {
                        markedComplete = false;
                        return;
                    }
                    // Reflect the newly unlocked Reading tab and updated status badge.
                    window.location.reload();
                })
                .catch(function () {
                    markedComplete = false;
                });
        }

        // Native direct-file video playback (MP4/WebM) keeps its existing tracking.
        if (video) {
            if (video.dataset.alreadyComplete === '1') {
                activeVideo = null;
            } else {
                video.addEventListener('ended', markVideoComplete);
                video.addEventListener('timeupdate', function () {
                    if (video.duration && video.currentTime / video.duration >= 0.95) {
                        markVideoComplete();
                    }
                });
            }
        }

        // Bunny Stream uses its official Player.js API for cross-origin iframe events.
        if (bunnyFrame) {
            if (bunnyFrame.dataset.alreadyComplete === '1') {
                activeVideo = null;
            } else if (window.playerjs && typeof window.playerjs.Player === 'function') {
                var bunnyPlayer = new window.playerjs.Player(bunnyFrame);

                bunnyPlayer.on('ended', markVideoComplete);
                bunnyPlayer.on('timeupdate', function (timingData) {
                    var data = timingData;

                    if (typeof data === 'string') {
                        try {
                            data = JSON.parse(data);
                        } catch (error) {
                            data = null;
                        }
                    }

                    if (data && data.data && typeof data.data === 'object') {
                        data = data.data;
                    }

                    if (!data) return;

                    var seconds = Number(data.seconds);
                    var duration = Number(data.duration);
                    if (duration > 0 && seconds / duration >= 0.95) {
                        markVideoComplete();
                    }
                });
            } else {
                console.error('Bunny Player.js did not load. Video playback will work, but automatic lesson completion tracking is unavailable.');
            }
        }

        // Lesson editor reading fallback (used when no separate Reading Passages are assigned).
        var lessonReading = document.querySelector('[data-tfp-lesson-reading]');
        if (lessonReading) {
            var lessonReadingButton = lessonReading.querySelector('[data-tfp-lesson-reading-complete]');
            var lessonReadingError = lessonReading.querySelector('.tfp-reading-lesson-error');

            if (lessonReadingButton && lessonReadingButton.disabled !== true) {
                lessonReadingButton.addEventListener('click', function () {
                    if (lessonReadingButton.disabled) return;

                    lessonReadingButton.disabled = true;
                    lessonReadingButton.textContent = 'Saving...';
                    if (lessonReadingError) lessonReadingError.textContent = '';

                    var body = new URLSearchParams({
                        action: 'tfp_week_mark_lesson_reading_complete',
                        tfp_week_nonce: tfpWeekSettings.nonce,
                        lesson_id: lessonReading.dataset.lessonId
                    });

                    fetch(tfpWeekSettings.ajaxUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: body.toString()
                    })
                        .then(function (res) { return res.json(); })
                        .then(function (res) {
                            if (res && res.success) {
                                window.location.reload();
                                return;
                            }
                            throw new Error(res && res.message ? res.message : 'Unable to save reading progress.');
                        })
                        .catch(function (error) {
                            lessonReadingButton.disabled = false;
                            lessonReadingButton.textContent = 'Mark Reading Complete';
                            if (lessonReadingError) lessonReadingError.textContent = error.message || 'A network error occurred.';
                        });
                });
            }
        }
        // --- Reading Tab Logic ---
        var readingLayout = document.querySelector('.tfp-reading-layout');
        if (readingLayout && readingLayout.dataset.readingMode !== 'lesson-content') {
            var lessonId = readingLayout.dataset.lessonId;
            var sidebarItems = readingLayout.querySelectorAll('.tfp-reading-item');
            var contentPanels = readingLayout.querySelectorAll('.tfp-reading-content-panel:not(.tfp-reading-all-done)');
            var allDonePanel = readingLayout.querySelector('.tfp-reading-all-done');

            function activateReading(id) {
                sidebarItems.forEach(function (item) {
                    item.classList.toggle('is-active', item.dataset.readingId === id);
                });
                contentPanels.forEach(function (panel) {
                    panel.classList.toggle('is-active', panel.dataset.contentId === id);
                });
                if (allDonePanel) {
                    allDonePanel.classList.remove('is-active');
                }
            }

            // Sidebar clicks
            sidebarItems.forEach(function (item) {
                item.querySelector('.tfp-reading-btn').addEventListener('click', function (e) {
                    e.preventDefault();
                    activateReading(item.dataset.readingId);
                });
            });

            // Start first reading button (default panel)
            var startFirstBtn = readingLayout.querySelector('.tfp-reading-start-first');
            if (startFirstBtn) {
                startFirstBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    var firstId = this.dataset.firstReading;
                    if (firstId) activateReading(firstId);
                });
            }

            // Previous button clicks
            readingLayout.querySelectorAll('.tfp-reading-prev').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    activateReading(this.dataset.target);
                });
            });

            // Continue/Mark Complete clicks
            readingLayout.querySelectorAll('.tfp-reading-mark-complete').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    var button = this;
                    var readingId = button.dataset.readingId;
                    var isLast = button.dataset.isLast === '1';
                    var nextId = button.dataset.next;

                    if (button.classList.contains('is-loading')) return;
                    button.classList.add('is-loading');
                    button.style.opacity = '0.7';

                    var body = new URLSearchParams({
                        action: 'tfp_week_mark_reading_complete',
                        tfp_week_nonce: tfpWeekSettings.nonce,
                        lesson_id: lessonId,
                        reading_id: readingId,
                        is_last: isLast ? '1' : '0'
                    });

                    fetch(tfpWeekSettings.ajaxUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: body.toString(),
                    })
                        .then(function (res) { return res.json(); })
                        .then(function (res) {
                            if (res.success) {
                                // Update sidebar status
                                var sidebarItem = readingLayout.querySelector('.tfp-reading-item[data-reading-id="' + readingId + '"]');
                                if (sidebarItem) {
                                    sidebarItem.classList.add('is-completed');
                                    sidebarItem.querySelector('.tfp-reading-item-status span').textContent = 'Completed';
                                    var sidebarBtn = sidebarItem.querySelector('.tfp-reading-btn');
                                    sidebarBtn.textContent = 'Review Reading';
                                    sidebarBtn.className = 'tfp-dash-btn tfp-dash-btn--sm tfp-reded-btn tfp-reading-btn';
                                }

                                // Update progress title
                                var titleEl = readingLayout.querySelector('.tfp-reading-progress-title');
                                if (titleEl && res.data && res.data.completed_count) {
                                    titleEl.textContent = 'Reading Progress — ' + res.data.completed_count + ' of ' + res.data.total + ' Completed';
                                }

                                if (isLast) {
                                    // Show all done panel
                                    contentPanels.forEach(function (p) { p.classList.remove('is-active'); });
                                    sidebarItems.forEach(function (p) { p.classList.remove('is-active'); });
                                    if (allDonePanel) allDonePanel.classList.add('is-active');

                                    // Unlock the homework tab globally (requires reload to update tab bar UI)
                                    setTimeout(function () {
                                        window.location.reload();
                                    }, 1500);
                                } else if (nextId) {
                                    activateReading(nextId);
                                }
                            }
                        })
                        .finally(function () {
                            button.classList.remove('is-loading');
                            button.style.opacity = '1';
                        });
                });
            });
        }

        // --- Meeting Test Missed Questions Client-side Tab Switcher (No Reload) ---
        var missedNavBtns = document.querySelectorAll('.tfp-week__meeting-test-nav-item');
        var missedPanels = document.querySelectorAll('.tfp-week__meeting-test-question-area');

        if (missedNavBtns.length > 0 && missedPanels.length > 0) {
            missedNavBtns.forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    var targetIndex = btn.getAttribute('data-missed-target');

                    missedNavBtns.forEach(function (b) { b.classList.remove('is-active'); });
                    btn.classList.add('is-active');

                    missedPanels.forEach(function (p) {
                        if (p.getAttribute('data-missed-panel') === targetIndex) {
                            p.style.display = 'block';
                            p.classList.add('is-active');
                        } else {
                            p.style.display = 'none';
                            p.classList.remove('is-active');
                        }
                    });
                });
            });
        }
    });
})();


/**
 * TFP Dashboard — Grades Page Interactive Features
 * 1. Filter grades table by week without page reload
 * 2. Section Mastery pagination (< 1-3 of 12 >) without page reload
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        normalizeStudentGradeActions();
        initProgramFilter();
        initWeekFilter();
        initMasteryPagination();
        initSectionMasteryInteractions();
    });

    /**
     * Student Grades is a read-only view. The "Add" label belongs to the
     * facilitator grading workflow and must never appear on this template.
     * Keep the existing destination so students can open the relevant week.
     */
    function normalizeStudentGradeActions() {
        var gradesPage = document.querySelector('.tfp-grades-page');
        if (!gradesPage) return;

        gradesPage.querySelectorAll('.tfp-grade-row .tfp-col-action a').forEach(function (link) {
            link.textContent = 'View';
            link.classList.remove('tfp-grade-btn--add');
            link.classList.add('tfp-grade-btn--view');
        });
    }

    /**
     * Switch the selected program on the server so all Grades data is rebuilt for that course.
     */
    function initProgramFilter() {
        var programSelect = document.getElementById('tfp-grades-program-select');
        if (!programSelect || programSelect.disabled) return;
        programSelect.addEventListener('change', function () {
            var courseId = String(programSelect.value || '').trim();
            if (!/^\d+$/.test(courseId)) return;
            var url = new URL(window.location.href);
            url.searchParams.set('course_id', courseId);
            url.searchParams.delete('mastery');
            url.searchParams.delete('section');
            url.searchParams.set('grades_refresh', String(Date.now()));
            window.location.assign(url.toString());
        });
    }

    /**
     * Apply the selected week to every Grades view, not only the main table.
     * The event is consumed by the mastery renderer after its data has loaded.
     */
    function initWeekFilter() {
        var weekSelect = document.getElementById('tfp-grades-week-select');
        var rows = document.querySelectorAll('.tfp-grade-row');
        if (!weekSelect || !rows.length) return;

        function applyWeekFilter() {
            var val = weekSelect.value;
            rows.forEach(function (row) {
                row.style.display = (val === 'all' || row.getAttribute('data-week-num') === val) ? '' : 'none';
            });

            var scrollContainer = document.querySelector('.tfp-grades-table-scroll');
            if (scrollContainer) scrollContainer.scrollTop = 0;

            document.dispatchEvent(new CustomEvent('tfp:grades-week-filter', {
                detail: { week: val }
            }));
        }

        weekSelect.addEventListener('change', applyWeekFilter);
        applyWeekFilter();
    }

    /**
     * Section Mastery pagination controls (< and >)
     */
    function initMasteryPagination() {
        var prevBtn = document.getElementById('tfpMasteryPrev');
        var nextBtn = document.getElementById('tfpMasteryNext');
        var counter = document.getElementById('tfpMasteryCounter');
        var cards = document.querySelectorAll('.tfp-section-card');

        if (!prevBtn || !nextBtn || !counter || !cards.length) return;

        var total = cards.length;
        var currentPage = 1;

        function getPageSize() {
            // Mobile shows 3 cards, Desktop shows 9 cards
            if (window.innerWidth <= 768) {
                return 3;
            }
            return 9;
        }

        function updateView() {
            var pageSize = getPageSize();
            var totalPages = Math.ceil(total / pageSize);

            if (currentPage > totalPages) {
                currentPage = totalPages;
            }
            if (currentPage < 1) {
                currentPage = 1;
            }

            var startIdx = (currentPage - 1) * pageSize;
            var endIdx = Math.min(startIdx + pageSize, total);

            cards.forEach(function (card, index) {
                if (index >= startIdx && index < endIdx) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
            });

            // Update counter text (e.g. "1-3 of 12" on mobile, "1-9 of 12" on desktop)
            counter.textContent = (startIdx + 1) + '-' + endIdx + ' of ' + total;

            prevBtn.disabled = currentPage === 1;
            nextBtn.disabled = currentPage === totalPages;
        }

        prevBtn.addEventListener('click', function () {
            if (currentPage > 1) {
                currentPage--;
                updateView();
            }
        });

        nextBtn.addEventListener('click', function () {
            var pageSize = getPageSize();
            var totalPages = Math.ceil(total / pageSize);
            if (currentPage < totalPages) {
                currentPage++;
                updateView();
            }
        });

        window.addEventListener('resize', function () {
            updateView();
        });

        // Initialize view
        updateView();
    }

    /**
     * Section Mastery Detail View Interactions
     * Handles instant transition between Section Overview and Section Mastery Detail
     */
    function initSectionMasteryInteractions() {
        var dataScript = document.getElementById('tfpMasteryDataJSON');
        if (!dataScript) return;

        var allData = {};
        try {
            allData = JSON.parse(dataScript.textContent);
        } catch (e) {
            console.error('Error parsing tfpMasteryDataJSON', e);
            return;
        }

        var overviewHeader = document.getElementById('tfpGradesOverviewHeader');
        var masteryHeader = document.getElementById('tfpGradesMasteryHeader');
        var overviewView = document.getElementById('tfpGradesOverview');
        var masteryView = document.getElementById('tfpGradesMasteryDetail');
        var backBtn = document.getElementById('tfpBtnBackSections');
        var backLinks = document.querySelectorAll('.tfp-btn-back-sections-crumb');
        var sectionCards = document.querySelectorAll('.tfp-section-card');

        if (!overviewView || !masteryView) return;

        function showMasteryView(sectionId, updateUrl) {
            var data = allData[sectionId];
            if (!data) return;

            renderMasteryDetail(filteredMasteryData(data, selectedWeek));

            if (overviewHeader) overviewHeader.style.display = 'none';
            if (masteryHeader) masteryHeader.style.display = '';
            overviewView.style.display = 'none';
            masteryView.style.display = '';

            if (updateUrl !== false) {
                var url = new URL(window.location.href);
                url.searchParams.set('mastery', sectionId);
                history.pushState({ view: 'mastery', section: sectionId }, '', url.toString());
            }

            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function showOverviewView(updateUrl) {
            if (masteryHeader) masteryHeader.style.display = 'none';
            if (overviewHeader) overviewHeader.style.display = '';
            masteryView.style.display = 'none';
            overviewView.style.display = '';

            if (updateUrl !== false) {
                var url = new URL(window.location.href);
                url.searchParams.delete('mastery');
                url.searchParams.delete('section');
                history.pushState({ view: 'overview' }, '', url.toString());
            }

            var scrollTarget = document.getElementById('tfpMasterySectionWrap');
            if (scrollTarget) {
                scrollTarget.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        var weekFilterControl = document.getElementById('tfp-grades-week-select');
        var selectedWeek = weekFilterControl ? weekFilterControl.value : 'all';
        var sectionRanges = {
            1:[1,3], 2:[4,6], 3:[7,12], 4:[13,18], 5:[19,22], 6:[23,29],
            7:[30,33], 8:[34,38], 9:[39,41], 10:[42,46], 11:[47,52], 12:[53,58]
        };

        function gradePercent(letter) {
            return ({A:95,B:85,C:75,D:65,F:50})[String(letter || '').toUpperCase()] || 0;
        }

        function filteredMasteryData(source, week) {
            if (week === 'all') return source;
            var row = (source.weekly_grades || []).find(function (item) { return String(item.wk) === String(week); });
            var rows = row ? [row] : [];
            var scores = [];
            rows.forEach(function (item) {
                ['hw','quiz','test'].forEach(function (key) {
                    if (item[key] && item[key] !== '—') scores.push(gradePercent(item[key]));
                });
            });
            var avg = scores.length ? Math.round(scores.reduce(function(a,b){return a+b;},0) / scores.length) : 0;
            var quiz = row && row.quiz && row.quiz !== '—' ? gradePercent(row.quiz) : 0;
            var test = row && row.test && row.test !== '—' ? gradePercent(row.test) : 0;
            var hw = row && row.hw && row.hw !== '—' ? gradePercent(row.hw) : 0;
            var copy = Object.assign({}, source);
            copy.subtitle = 'Week ' + week + ' • Viewing your performance';
            copy.metrics = {
                mastery_pct: avg,
                mastery_sub: scores.length ? (avg >= 85 ? 'Mastered' : 'In Progress') : 'No graded data',
                concepts_ratio: scores.length ? (avg >= 85 ? '6 of 6' : '0 of 6') : '—',
                concepts_sub: scores.length ? (avg >= 85 ? 'All concepts mastered' : 'To review') : 'No graded data yet',
                quiz_avg: quiz,
                quiz_sub: quiz ? 'Selected week' : 'No graded quiz',
                test_score: test,
                test_sub: test ? 'Selected week' : 'No graded test'
            };
            copy.weekly_grades = rows;
            copy.know_well = avg >= 70 ? [{label: source.title, pct: avg}] : [];
            copy.review_concepts = avg > 0 && avg < 70 ? [{label: source.title, pct: avg, color_class: 'red'}] : [];
            copy.trends = [
                {label:'Quiz Avg',pct:quiz,status:quiz ? (quiz>=80?'Strong':'Developing'):'Pending',color_class:quiz>=80?'teal':'mustard'},
                {label:'Homework Avg',pct:hw,status:hw ? (hw>=80?'Strong':'Developing'):'Pending',color_class:hw>=80?'teal':'mustard'},
                {label:'Test Avg',pct:test,status:test ? (test>=80?'Strong':'Developing'):'Pending',color_class:test>=80?'teal':'mustard'}
            ];
            copy.suggested_review = (source.suggested_review || []).filter(function(item) {
                return item.text.indexOf('Week ' + week + ' ') === 0;
            });
            copy.suggested_review_message = copy.suggested_review.length ? '' : (scores.length ? 'No review suggestions for this week.' : 'No graded data available for this week.');
            copy.benchmarks = (source.benchmarks || []).map(function(item) {
                return Object.assign({}, item, {score: scores.length ? avg + '%' : '0%'});
            });
            return copy;
        }

        var overviewCardOriginals = {};
        function applyWeekToOverview(week) {
            var cards = document.querySelectorAll('.tfp-section-card');
            cards.forEach(function(card) {
                var id = parseInt(card.getAttribute('data-section-index'), 10);
                var statusWrap = card.querySelector('.tfp-section-card__status-wrap');
                var badge = card.querySelector('.tfp-section-card__badge');
                var stats = card.querySelectorAll('.tfp-section-card__stat-val');
                if (!overviewCardOriginals[id]) {
                    overviewCardOriginals[id] = {
                        statusHtml: statusWrap ? statusWrap.innerHTML : '',
                        badgeText: badge ? badge.textContent : '',
                        badgeClass: badge ? badge.className : '',
                        stats: Array.prototype.map.call(stats, function(el){ return el.textContent; })
                    };
                }
                // Never hide sections: the selected week must recalculate every card.
                card.style.display = '';
                if (week === 'all') {
                    var original = overviewCardOriginals[id];
                    if (statusWrap) statusWrap.innerHTML = original.statusHtml;
                    if (badge) { badge.textContent = original.badgeText; badge.className = original.badgeClass; }
                    Array.prototype.forEach.call(stats, function(el, index){ el.textContent = original.stats[index] || '—'; });
                    return;
                }

                var detail = allData[id] ? filteredMasteryData(allData[id], week) : null;
                // A weekly row can exist even when every assessment is ungraded.
                // Treat the section as started only when the selected week has a scored assessment.
                var hasWeekData = !!(detail && detail.metrics && detail.metrics.mastery_sub !== 'No graded data');
                var pct = hasWeekData ? (Number(detail.metrics.mastery_pct) || 0) : 0;
                var status = !hasWeekData ? 'Not Started' : (pct >= 85 ? 'Good' : 'In Progress');
                if (statusWrap) {
                    var fillClass = pct >= 85 ? 'tfp-section-card__progress-fill--teal' : 'tfp-section-card__progress-fill--mustard';
                    var label = !hasWeekData ? 'Not Started...' : (pct >= 85 ? pct + '%' : 'In Progress...');
                    statusWrap.innerHTML = '<div class="' + (!hasWeekData ? 'tfp-section-card__not-started' : (pct >= 85 ? 'tfp-section-card__pct' : 'tfp-section-card__in-progress')) + '">' + label + '</div>' +
                        '<div class="tfp-section-card__progress"><div class="tfp-section-card__progress-fill ' + (hasWeekData ? fillClass : '') + '" style="width:' + (hasWeekData ? pct : 0) + '%"></div></div>';
                }
                if (badge) {
                    badge.textContent = status;
                    badge.className = 'tfp-section-card__badge tfp-section-card__badge--' + (!hasWeekData ? 'not_started' : (pct >= 85 ? 'good' : 'in_progress'));
                }
                if (stats.length) {
                    var row = hasWeekData ? detail.weekly_grades[0] : null;
                    stats[0].textContent = row && row.attendance === 'PRE' ? '100' : '—';
                    stats[1].textContent = '—';
                    stats[2].textContent = '—';
                }
            });
        }

        document.addEventListener('tfp:grades-week-filter', function(event) {
            selectedWeek = event.detail && event.detail.week ? event.detail.week : 'all';
            applyWeekToOverview(selectedWeek);
            var url = new URL(window.location.href);
            var currentId = parseInt(url.searchParams.get('mastery') || url.searchParams.get('section') || '0', 10);
            if (currentId && allData[currentId]) renderMasteryDetail(filteredMasteryData(allData[currentId], selectedWeek));
        });
        applyWeekToOverview(selectedWeek);

        function renderMasteryDetail(data) {
            // Update Title & Subtitle & Crumb
            var crumbEl = document.getElementById('tfpMasteryCrumbCurrent');
            if (crumbEl) crumbEl.textContent = data.crumb_section;

            var titleNameEl = document.getElementById('tfpMasteryTitleName');
            if (titleNameEl) titleNameEl.textContent = data.title;

            var subEl = document.getElementById('tfpMasterySubtitleText');
            if (subEl) subEl.textContent = data.subtitle;

            // Benchmarks
            var benchmarksContainer = document.getElementById('tfpMasteryBenchmarks');
            if (benchmarksContainer && data.benchmarks) {
                benchmarksContainer.innerHTML = data.benchmarks.map(function (b, idx) {
                    var activeCls = idx === 0 ? ' is-active' : '';
                    return '<div class="tfp-benchmark-pill' + activeCls + '" data-code="' + escapeHtml(b.code) + '">' +
                        '<span class="tfp-benchmark-pill__code">' + escapeHtml(b.code) + '</span>' +
                        '<span class="tfp-benchmark-pill__title">' + escapeHtml(b.title) + '</span>' +
                        '<span class="tfp-benchmark-pill__score">' + escapeHtml(b.score) + '</span>' +
                        '</div>';
                }).join('');

                // Attach pill click
                benchmarksContainer.querySelectorAll('.tfp-benchmark-pill').forEach(function (pill) {
                    pill.addEventListener('click', function () {
                        benchmarksContainer.querySelectorAll('.tfp-benchmark-pill').forEach(function (p) {
                            p.classList.remove('is-active');
                        });
                        pill.classList.add('is-active');
                    });
                });
            }

            // 4 Metrics
            var m = data.metrics || {};
            setElementText('tfpMetricMasteryPct', (m.mastery_pct || 0) + '%');
            setElementText('tfpMetricMasterySub', m.mastery_sub || '');
            setElementText('tfpMetricConceptsRatio', m.concepts_ratio || '');
            setElementText('tfpMetricConceptsSub', m.concepts_sub || '');
            setElementText('tfpMetricQuizAvg', (m.quiz_avg || 0) + '%');
            setElementText('tfpMetricQuizSub', m.quiz_sub || '');
            setElementText('tfpMetricTestScore', (m.test_score || 0) + '%');
            setElementText('tfpMetricTestSub', m.test_sub || '');

            // Know Well Titles
            var dynTitles = document.querySelectorAll('.tfp-dyn-section-title');
            dynTitles.forEach(function (t) {
                t.textContent = data.title;
            });

            // Know Well list
            var knowWellList = document.getElementById('tfpKnowWellList');
            if (knowWellList && data.know_well) {
                knowWellList.innerHTML = data.know_well.map(function (kw) {
                    return '<div class="tfp-concept-bar-row">' +
                        '<span class="tfp-concept-bar-row__label">' + escapeHtml(kw.label) + '</span>' +
                        '<div class="tfp-concept-bar-row__meter">' +
                        '<div class="tfp-concept-bar-track">' +
                        '<div class="tfp-concept-bar-fill tfp-concept-bar-fill--teal" style="width: ' + kw.pct + '%;"></div>' +
                        '</div>' +
                        '<span class="tfp-concept-bar-row__pct tfp-concept-bar-row__pct--teal">' + kw.pct + '%</span>' +
                        '</div>' +
                        '</div>';
                }).join('');
            }

            // Concepts to Review
            var reviewList = document.getElementById('tfpReviewList');
            if (reviewList && data.review_concepts) {
                reviewList.innerHTML = data.review_concepts.map(function (rc) {
                    var col = rc.color_class || 'red';
                    return '<div class="tfp-concept-bar-row">' +
                        '<span class="tfp-concept-bar-row__label">' + escapeHtml(rc.label) + '</span>' +
                        '<div class="tfp-concept-bar-row__meter">' +
                        '<div class="tfp-concept-bar-track">' +
                        '<div class="tfp-concept-bar-fill tfp-concept-bar-fill--' + col + '" style="width: ' + rc.pct + '%;"></div>' +
                        '</div>' +
                        '<span class="tfp-concept-bar-row__pct tfp-concept-bar-row__pct--' + col + '">' + rc.pct + '%</span>' +
                        '</div>' +
                        '</div>';
                }).join('');
            }

            // Suggested Review
            var suggList = document.getElementById('tfpSuggestedReviewItems');
            if (suggList && data.suggested_review) {
                suggList.innerHTML = data.suggested_review.length ? data.suggested_review.map(function (sr) {
                    return '<a href="' + escapeHtml(sr.url) + '" class="tfp-suggested-review__item">' +
                        '<span class="tfp-suggested-review__icon" aria-hidden="true">' + escapeHtml(sr.icon) + '</span>' +
                        '<span class="tfp-suggested-review__text">' + escapeHtml(sr.text) + '</span>' +
                        '</a>';
                }).join('') : '<p class="tfp-week__meeting-empty">' + escapeHtml(data.suggested_review_message || 'No review suggestions are available right now.') + '</p>';
            }

            // Weekly Grades Table
            var gradesBody = document.getElementById('tfpMasteryWeeklyGradesBody');
            if (gradesBody && data.weekly_grades) {
                gradesBody.innerHTML = data.weekly_grades.map(function (wg) {
                    var wkPadded = (wg.wk < 10 ? '0' : '') + wg.wk;
                    return '<tr>' +
                        '<td class="tfp-col-wk">' + wkPadded + '</td>' +
                        '<td class="tfp-col-lesson">' + escapeHtml(wg.lesson) + '</td>' +
                        '<td class="tfp-col-badge">' + renderCircleBadge(wg.hw) + '</td>' +
                        '<td class="tfp-col-badge">' + renderCircleBadge(wg.quiz) + '</td>' +
                        '<td class="tfp-col-badge">' + renderCircleBadge(wg.test) + '</td>' +
                        '</tr>';
                }).join('');
            }

            // Performance Trends
            var trendsList = document.getElementById('tfpTrendsList');
            if (trendsList && data.trends) {
                trendsList.innerHTML = data.trends.map(function (tr) {
                    var col = tr.color_class || 'teal';
                    return '<div class="tfp-trend-row">' +
                        '<div class="tfp-trend-row__head">' +
                        '<span class="tfp-trend-row__label">' + escapeHtml(tr.label) + '</span>' +
                        '<div class="tfp-trend-row__stats">' +
                        '<span class="tfp-trend-row__pct tfp-trend-row__pct--' + col + '">' + tr.pct + '%</span>' +
                        '<span class="tfp-trend-row__status tfp-trend-row__status--' + col + '">' + escapeHtml(tr.status) + '</span>' +
                        '</div>' +
                        '</div>' +
                        '<div class="tfp-trend-track">' +
                        '<div class="tfp-trend-fill tfp-trend-fill--' + col + '" style="width: ' + tr.pct + '%;"></div>' +
                        '</div>' +
                        '</div>';
                }).join('');
            }
        }

        function setElementText(id, text) {
            var el = document.getElementById(id);
            if (el) el.textContent = text;
        }

        function renderCircleBadge(letter) {
            if (!letter || letter === '—') {
                return '<span class="tfp-grade-circle tfp-grade-circle--empty">—</span>';
            }
            var l = letter.toUpperCase();
            var cls = 'tfp-grade-circle--default';
            if (l === 'A') cls = 'tfp-grade-circle--a';
            else if (l === 'B') cls = 'tfp-grade-circle--b';
            else if (l === 'C') cls = 'tfp-grade-circle--c';
            else if (l === 'D') cls = 'tfp-grade-circle--d';
            else if (l === 'F') cls = 'tfp-grade-circle--f';
            return '<span class="tfp-grade-circle ' + cls + '">' + l + '</span>';
        }

        function escapeHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        // Section Cards click event
        sectionCards.forEach(function (card) {
            card.addEventListener('click', function (e) {
                if (e) e.preventDefault();
                var sIdx = parseInt(card.getAttribute('data-section-index'), 10);
                if (sIdx >= 1) {
                    showMasteryView(sIdx, true);
                }
            });
            card.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    var sIdx = parseInt(card.getAttribute('data-section-index'), 10);
                    if (sIdx >= 1) {
                        showMasteryView(sIdx, true);
                    }
                }
            });
        });

        // Back button event
        if (backBtn) {
            backBtn.addEventListener('click', function (e) {
                e.preventDefault();
                showOverviewView(true);
            });
        }

        backLinks.forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                showOverviewView(true);
            });
        });

        // Handle Browser Back/Forward navigation
        window.addEventListener('popstate', function () {
            var url = new URL(window.location.href);
            var mParam = url.searchParams.get('mastery') || url.searchParams.get('section');
            if (mParam) {
                var sIdx = parseInt(mParam, 10);
                if (sIdx >= 1 && allData[sIdx]) {
                    showMasteryView(sIdx, false);
                    return;
                }
            }
            showOverviewView(false);
        });

        // Initial check on load
        var initialUrl = new URL(window.location.href);
        var initialMastery = initialUrl.searchParams.get('mastery') || initialUrl.searchParams.get('section');
        if (initialMastery) {
            var initId = parseInt(initialMastery, 10);
            if (initId >= 1 && allData[initId]) {
                showMasteryView(initId, false);
            }
        }
    }
})();

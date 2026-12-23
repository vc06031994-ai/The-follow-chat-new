/**
 * Week player → Quiz tab.
 *
 * Matches the Figma quiz flow:
 *   start → question (one at a time, Previous / Next / Submit Answers)
 *         → result (text summary + pass/fail badge)
 *         → review (one answer at a time: Your Answer / Correct Answer / Explanation)
 *
 * Answers auto-save silently via AJAX; grading happens server-side on submit.
 * Submit and Retake are direct actions (no confirmation popup, matching Figma).
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        if (typeof tfpWeekSettings === 'undefined') return;

        var quizWrap = document.querySelector('.tfp-week__quiz');
        if (!quizWrap) return;

        var lessonId = quizWrap.getAttribute('data-lesson-id');
        var currentState = quizWrap.getAttribute('data-state') || 'state-start';
        var totalQuestions = parseInt(quizWrap.getAttribute('data-total') || '0', 10);
        var hasResult = quizWrap.getAttribute('data-has-result') === '1';

        var panels = {
            'state-start': quizWrap.querySelector('.tfp-quiz-state-start'),
            'state-question': quizWrap.querySelector('.tfp-quiz-state-question'),
            'state-result': quizWrap.querySelector('.tfp-quiz-state-result'),
            'state-review': quizWrap.querySelector('.tfp-quiz-state-review')
        };

        var qContainers = quizWrap.querySelectorAll('.tfp-quiz-question');
        var reviewItems = quizWrap.querySelectorAll('.tfp-quiz-review-item');
        var backFooter = document.querySelector('.tfp-quiz-back');
        var activeQuestionIndex = 0;
        var activeReviewIndex = 0;

        function switchState(newState) {
            currentState = newState;
            for (var key in panels) {
                if (panels[key]) panels[key].hidden = (key !== newState);
            }
            if (backFooter) backFooter.hidden = newState !== 'state-start';
        }

        function showQuestion(index) {
            activeQuestionIndex = index;
            qContainers.forEach(function (el) {
                el.hidden = (parseInt(el.getAttribute('data-index'), 10) !== index);
            });
        }

        function showReview(index) {
            if (index < 0 || index >= reviewItems.length) return;
            activeReviewIndex = index;
            reviewItems.forEach(function (el) {
                el.hidden = (parseInt(el.getAttribute('data-index'), 10) !== index);
            });
            var reviewRail = quizWrap.querySelector('.tfp-quiz-review-rail');
            if (reviewRail) {
                var progress = reviewItems.length ? ((index + 1) / reviewItems.length) * 100 : 0;
                reviewRail.style.setProperty('--tfp-quiz-rail-progress', progress + '%');
            }
            quizWrap.querySelectorAll('.tfp-quiz-review-rail-btn').forEach(function (btn) {
                var active = parseInt(btn.getAttribute('data-review-index'), 10) === index;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-current', active ? 'step' : 'false');
            });
        }

        function post(action, data, onDone) {
            var body = new URLSearchParams();
            body.append('action', action);
            body.append('tfp_week_nonce', tfpWeekSettings.nonce);
            body.append('lesson_id', lessonId);
            for (var k in data) {
                body.append(k, data[k]);
            }

            return fetch(tfpWeekSettings.ajaxUrl, {
                method: 'POST',
                body: body
            })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (typeof onDone === 'function') onDone(res);
                    return res;
                })
                .catch(function (err) {
                    console.error(err);
                    var failure = { success: false, message: tfpWeekSettings.networkError || 'A network error occurred.' };
                    if (typeof onDone === 'function') onDone(failure);
                    return failure;
                });
        }

        // --- Start Quiz ----------------------------------------------------
        var startBtn = quizWrap.querySelector('.tfp-quiz-start-btn');
        if (startBtn) {
            startBtn.addEventListener('click', function () {
                switchState('state-question');
                if (totalQuestions > 0) showQuestion(0);
            });
        }

        // --- Question navigation -------------------------------------------
        var prevBtns = quizWrap.querySelectorAll('.tfp-quiz-prev');
        var nextBtns = quizWrap.querySelectorAll('.tfp-quiz-next');

        prevBtns.forEach(function (btn) {
            btn.addEventListener('click', function () { showQuestion(activeQuestionIndex - 1); });
        });

        nextBtns.forEach(function (btn) {
            btn.addEventListener('click', function () { showQuestion(activeQuestionIndex + 1); });
        });

        // --- Auto-save on answer change (ordered per question) -------------
        // Keep a promise chain per question so rapid answer changes cannot
        // finish out of order and overwrite the student's latest selection.
        var answerSaveQueues = {};

        function queueAnswerSave(questionId, selectedIndex) {
            var previous = answerSaveQueues[questionId] || Promise.resolve();

            answerSaveQueues[questionId] = previous
                .catch(function () { return null; })
                .then(function () {
                    return post('tfp_week_save_quiz_answer', {
                        question_id: questionId,
                        selected_index: selectedIndex
                    });
                })
                .then(function (res) {
                    if (!res || !res.success) {
                        throw new Error((res && res.message) || 'Could not save your answer.');
                    }
                    return res;
                });

            return answerSaveQueues[questionId];
        }

        qContainers.forEach(function (container) {
            var qId = container.getAttribute('data-question-id');
            container.querySelectorAll('input[type="radio"]').forEach(function (input) {
                input.addEventListener('change', function () {
                    if (hasResult) return;
                    queueAnswerSave(qId, input.value).catch(function (err) {
                        console.error('Quiz answer auto-save failed:', err);
                    });
                });
            });
        });

        // --- Submit Answers ------------------------------------------------
        var submitBtn = quizWrap.querySelector('.tfp-quiz-submit-btn');
        if (submitBtn) {
            submitBtn.addEventListener('click', function () {
                if (submitBtn.disabled || hasResult) return;

                var original = submitBtn.textContent;
                submitBtn.textContent = tfpWeekSettings.submittingText || 'Submitting...';
                submitBtn.disabled = true;

                // Flush every currently selected answer before asking the
                // server to grade. This removes the first-click race where
                // the final radio change is still being auto-saved.
                var flushPromises = [];

                qContainers.forEach(function (container) {
                    var selected = container.querySelector('input[type="radio"]:checked');
                    if (!selected) return;

                    var questionId = container.getAttribute('data-question-id');
                    flushPromises.push(queueAnswerSave(questionId, selected.value));
                });

                Promise.all(flushPromises)
                    .then(function () {
                        return post('tfp_week_submit_quiz', {});
                    })
                    .then(function (res) {
                        if (res && res.success) {
                            window.location.reload(); // server-rendered result appears
                            return;
                        }

                        alert((res && res.message) || tfpWeekSettings.submitError || 'Error submitting quiz.');
                        submitBtn.textContent = original;
                        submitBtn.disabled = false;
                    })
                    .catch(function (err) {
                        console.error('Quiz submission failed:', err);
                        alert((err && err.message) || tfpWeekSettings.submitError || 'Could not save all answers. Please try again.');
                        submitBtn.textContent = original;
                        submitBtn.disabled = false;
                    });
            });
        }

        // --- Result → Review Answers ---------------------------------------
        var reviewBtn = quizWrap.querySelector('.tfp-quiz-review-answers-btn');
        if (reviewBtn) {
            reviewBtn.addEventListener('click', function () {
                showReview(0);
                switchState('state-review');
            });
        }

        // --- Review navigation ---------------------------------------------
        quizWrap.querySelectorAll('.tfp-quiz-review-rail-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                showReview(parseInt(btn.getAttribute('data-review-index'), 10));
            });
        });

        quizWrap.querySelectorAll('.tfp-quiz-review-prev').forEach(function (btn) {
            btn.addEventListener('click', function () { showReview(activeReviewIndex - 1); });
        });

        quizWrap.querySelectorAll('.tfp-quiz-review-next').forEach(function (btn) {
            btn.addEventListener('click', function () { showReview(activeReviewIndex + 1); });
        });

        // --- Review → Result -----------------------------------------------
        quizWrap.querySelectorAll('.tfp-quiz-review-result-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchState('state-result');
            });
        });

        // --- Retake Quiz (direct) ------------------------------------------
        quizWrap.querySelectorAll('.tfp-quiz-retake-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var original = btn.textContent;
                btn.textContent = tfpWeekSettings.submittingText || 'Submitting...';
                btn.disabled = true;

                post('tfp_week_reset_quiz', {}, function (res) {
                    if (res.success) {
                        window.location.reload(); // back to the Start screen
                    } else {
                        alert(res.message || tfpWeekSettings.submitError || 'Error.');
                        btn.textContent = original;
                        btn.disabled = false;
                    }
                });
            });
        });

        // Initialise the active question / review view on load.
        if (currentState === 'state-question' && totalQuestions > 0) {
            showQuestion(0);
        }
        if (currentState === 'state-review') {
            showReview(0);
        }
    });
})();

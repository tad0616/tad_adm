(function () {
    'use strict';

    function updateUpgradeDialog() {
        // GLightbox 使用響應式外框尺寸（90vw/90vh），不需手動呼叫舊版 FancyBox update()
    }

    window.tadAdmUpgradeProgress = {
        token: function () {
            if (!window.crypto || !window.crypto.getRandomValues) {
                return '';
            }
            var bytes = new Uint8Array(16);
            window.crypto.getRandomValues(bytes);
            return Array.prototype.map.call(bytes, function (value) {
                return ('0' + value.toString(16)).slice(-2);
            }).join('');
        },
        bindSshForm: function (form, content, status, result, uncertain, endpoint, confirmedContent) {
            var submitted = false;
            var stopProgress;
            var canFetch = typeof window.fetch === 'function' &&
                typeof window.FormData === 'function' &&
                typeof window.DOMParser === 'function';

            function extractResponseText(doc) {
                if (!doc || !doc.body) {
                    return '';
                }
                var bodyCopy = doc.body.cloneNode(true);
                bodyCopy.querySelectorAll('script, style').forEach(function (node) {
                    node.remove();
                });
                var text = (bodyCopy.textContent || '').replace(/\s+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
                if (text.length > 2000) {
                    text = text.slice(0, 2000) + '…';
                }
                return text;
            }

            function resolveSameOriginUrl(rawUrl) {
                if (!rawUrl) {
                    return window.location.href;
                }
                try {
                    var parsed = new URL(rawUrl, window.location.href);
                    if (parsed.origin === window.location.origin) {
                        return parsed.toString();
                    }
                } catch (error) {
                    // 忽略無效網址，退回目前頁面
                }
                return window.location.href;
            }

            function finishWithDocument(doc, showIframeOnUnconfirmed) {
                var confirmed = !!(doc && doc.getElementById('tad-adm-upgrade-handoff'));
                var handoffContent = doc ? doc.getElementById('tad-adm-upgrade-handoff-content') : null;
                var errorNode = doc ? doc.getElementById('tad-adm-upgrade-error') : null;
                var handled = confirmed || !!errorNode;
                submitted = false;
                if (handled && stopProgress) {
                    stopProgress();
                }
                content.hidden = true;
                status.hidden = handled;
                uncertain.hidden = handled;
                if (confirmed && handoffContent && confirmedContent) {
                    confirmedContent.textContent = '';
                    var copy = handoffContent.cloneNode(true);
                    copy.querySelectorAll('script').forEach(function (script) {
                        script.remove();
                    });
                    confirmedContent.appendChild(copy);
                    confirmedContent.hidden = false;
                    result.hidden = true;
                } else if (errorNode && confirmedContent) {
                    confirmedContent.textContent = '';
                    var alertBox = document.createElement('div');
                    alertBox.className = 'alert alert-danger mt-2 mb-0';
                    alertBox.setAttribute('role', 'alert');
                    var errCopy = errorNode.cloneNode(true);
                    errCopy.removeAttribute('id');
                    errCopy.querySelectorAll('script').forEach(function (script) {
                        script.remove();
                    });
                    alertBox.appendChild(errCopy);
                    confirmedContent.appendChild(alertBox);

                    var backLink = document.createElement('a');
                    backLink.className = 'btn btn-primary mt-3';
                    backLink.href = resolveSameOriginUrl(errorNode.getAttribute('data-redirect-url'));
                    backLink.textContent = status.getAttribute('data-progress-back') || 'Back';
                    confirmedContent.appendChild(backLink);

                    confirmedContent.hidden = false;
                    result.hidden = true;
                } else if (showIframeOnUnconfirmed) {
                    result.hidden = false;
                } else {
                    result.hidden = true;
                    var errText = extractResponseText(doc);
                    if (errText && confirmedContent) {
                        confirmedContent.textContent = '';
                        var pre = document.createElement('pre');
                        pre.className = 'alert alert-danger mt-2 mb-0';
                        pre.style.whiteSpace = 'pre-wrap';
                        pre.textContent = errText;
                        confirmedContent.appendChild(pre);
                        confirmedContent.hidden = false;
                    }
                }
                updateUpgradeDialog();
            }

            result.addEventListener('load', function () {
                if (!submitted || canFetch) {
                    return;
                }
                var doc = null;
                try {
                    if (result.contentWindow.location.href === 'about:blank') {
                        return;
                    }
                    doc = result.contentDocument;
                } catch (error) {
                    doc = null;
                }
                finishWithDocument(doc, true);
            });

            form.addEventListener('submit', function (event) {
                if (event.submitter && event.submitter.name === 'clear_ssh_cache') {
                    form.removeAttribute('target');
                    return;
                }
                if (submitted) {
                    event.preventDefault();
                    return;
                }
                submitted = true;
                var token = window.tadAdmUpgradeProgress.token();
                form.elements.upgrade_progress_token.value = token;
                var formData = canFetch ? new window.FormData(form) : null;
                if (canFetch) {
                    event.preventDefault();
                } else {
                    form.target = result.name;
                }
                content.hidden = true;
                status.hidden = false;
                status.textContent = status.getAttribute(token ? 'data-progress-wait' : 'data-progress-error');
                status.focus();
                var submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                }
                if (token) {
                    stopProgress = window.tadAdmUpgradeProgress.start(status, token, endpoint);
                }
                updateUpgradeDialog();

                if (canFetch) {
                    var actionUrl = form.getAttribute('action') || window.location.href;
                    window.fetch(actionUrl, {
                        method: (form.getAttribute('method') || 'POST').toUpperCase(),
                        body: formData,
                        credentials: 'same-origin'
                    }).then(function (response) {
                        return response.text();
                    }).then(function (html) {
                        var doc = new window.DOMParser().parseFromString(html, 'text/html');
                        finishWithDocument(doc, false);
                    }).catch(function () {
                        submitted = false;
                        content.hidden = true;
                        status.hidden = false;
                        uncertain.hidden = false;
                        result.hidden = true;
                        updateUpgradeDialog();
                    });
                }
            });
        },
        bindSshButton: function (form, submitBtn, endpoint, initialMessage, liveRegion) {
            if (!form || !submitBtn) {
                return;
            }
            var submitted = false;
            var stopped = false;
            var timer = null;
            var request = null;
            var originalNodes = [];
            Array.prototype.forEach.call(submitBtn.childNodes, function (node) {
                originalNodes.push(node.cloneNode(true));
            });
            var clearBtn = form.querySelector('button[name="clear_ssh_cache"]');
            var textInputs = form.querySelectorAll('input[type="text"], input[type="password"]');

            function setButtonStatus(text) {
                if (!text) {
                    return;
                }
                if (submitBtn.dataset.tadAdmStatusText === text) {
                    return;
                }
                submitBtn.dataset.tadAdmStatusText = text;
                submitBtn.textContent = '';
                var spinner = document.createElement('span');
                spinner.className = 'spinner-border spinner-border-sm me-1';
                spinner.setAttribute('role', 'status');
                spinner.setAttribute('aria-hidden', 'true');
                submitBtn.appendChild(spinner);
                submitBtn.appendChild(document.createTextNode(text));
                if (liveRegion) {
                    liveRegion.textContent = text;
                }
            }

            function stopPolling() {
                stopped = true;
                if (timer) {
                    window.clearTimeout(timer);
                    timer = null;
                }
                if (request) {
                    request.abort();
                    request = null;
                }
            }

            function resetFormState() {
                stopPolling();
                submitted = false;
                stopped = false;
                delete submitBtn.dataset.tadAdmStatusText;
                submitBtn.disabled = false;
                submitBtn.removeAttribute('aria-busy');
                submitBtn.textContent = '';
                originalNodes.forEach(function (node) {
                    submitBtn.appendChild(node.cloneNode(true));
                });
                if (clearBtn) {
                    clearBtn.disabled = false;
                }
                Array.prototype.forEach.call(textInputs, function (input) {
                    input.readOnly = false;
                });
                if (liveRegion) {
                    liveRegion.textContent = '';
                }
            }

            function startPolling(token) {
                stopped = false;
                function poll() {
                    if (stopped) {
                        return;
                    }
                    request = new XMLHttpRequest();
                    request.open('GET', endpoint + '?token=' + encodeURIComponent(token), true);
                    request.timeout = 10000;
                    request.onload = function () {
                        if (stopped) {
                            return;
                        }
                        if (request.status === 200) {
                            try {
                                var data = JSON.parse(request.responseText);
                                if (data && typeof data.message === 'string' && data.message !== '') {
                                    setButtonStatus(data.message);
                                }
                            } catch (error) {
                                // 忽略暫時性解析錯誤，維持目前狀態文字
                            }
                        }
                        timer = window.setTimeout(poll, 600);
                    };
                    request.onerror = request.ontimeout = function () {
                        if (!stopped) {
                            timer = window.setTimeout(poll, 1500);
                        }
                    };
                    request.send();
                }
                timer = window.setTimeout(poll, 300);
            }

            window.addEventListener('pagehide', stopPolling);
            window.addEventListener('pageshow', function (event) {
                if (event.persisted) {
                    resetFormState();
                }
            });

            form.addEventListener('submit', function (event) {
                if (event.submitter && event.submitter.name === 'clear_ssh_cache') {
                    return;
                }
                if (submitted) {
                    event.preventDefault();
                    return;
                }
                submitted = true;
                var token = window.tadAdmUpgradeProgress.token();
                if (form.elements.upgrade_progress_token) {
                    form.elements.upgrade_progress_token.value = token;
                }
                Array.prototype.forEach.call(textInputs, function (input) {
                    input.readOnly = true;
                });
                if (clearBtn) {
                    clearBtn.disabled = true;
                }
                submitBtn.disabled = true;
                submitBtn.setAttribute('aria-busy', 'true');
                setButtonStatus(initialMessage);
                if (token) {
                    startPolling(token);
                }
            });
        },
        start: function (element, token, endpoint) {
            var stopped = false;
            var timer;
            var request;
            var startedAt = Date.now();
            var stateStartedAt = startedAt;
            var receivedStatus = false;
            var maxExecutionTime = null;
            var stepsElement = document.createElement('div');
            stepsElement.className = 'tad-adm-progress-steps';
            stepsElement.hidden = true;
            var heading = document.createElement('strong');
            heading.textContent = element.getAttribute('data-progress-steps');
            var position = document.createElement('div');
            var bar = document.createElement('progress');
            bar.setAttribute('aria-label', heading.textContent);
            var list = document.createElement('ol');
            stepsElement.appendChild(heading);
            stepsElement.appendChild(position);
            stepsElement.appendChild(bar);
            stepsElement.appendChild(list);
            element.insertAdjacentElement('beforebegin', stepsElement);
            var lastSteps = '';
            var lastCurrent = -1;
            var timerElement = document.createElement('div');
            timerElement.className = 'tad-adm-progress-timer small text-muted mt-2';
            timerElement.setAttribute('role', 'timer');
            element.insertAdjacentElement('afterend', timerElement);

            function setStatus(message) {
                if (element.textContent !== message) {
                    element.textContent = message;
                    stateStartedAt = Date.now();
                    updateUpgradeDialog();
                }
            }

            function renderSteps(steps, current) {
                if (!Array.isArray(steps) || !steps.length ||
                    !steps.every(function (step) { return typeof step === 'string'; }) ||
                    !Number.isInteger(current) || current < 0 || current >= steps.length) {
                    return;
                }
                var serialized = JSON.stringify(steps);
                if (serialized !== lastSteps) {
                    list.textContent = '';
                    steps.forEach(function (step) {
                        var item = document.createElement('li');
                        item.textContent = step;
                        list.appendChild(item);
                    });
                    lastSteps = serialized;
                    lastCurrent = -1;
                }
                if (current !== lastCurrent) {
                    Array.prototype.forEach.call(list.children, function (item, index) {
                        item.className = index < current ? 'completed' : (index === current ? 'current' : '');
                        if (index === current) {
                            item.setAttribute('aria-current', 'step');
                        } else {
                            item.removeAttribute('aria-current');
                        }
                    });
                    var positionText = element.getAttribute('data-progress-position')
                        .replace('%1$s', current + 1).replace('%2$s', steps.length);
                    position.textContent = positionText;
                    bar.max = steps.length;
                    bar.value = current;
                    bar.setAttribute('aria-valuetext', positionText);
                    stepsElement.hidden = false;
                    var currentItem = list.children[current];
                    list.scrollTop = Math.max(0, currentItem.offsetTop - list.offsetTop - list.clientHeight / 2);
                    lastCurrent = current;
                    updateUpgradeDialog();
                }
            }

            function renderTimer() {
                var elapsed = Math.floor((Date.now() - stateStartedAt) / 1000);
                var elapsedText = element.getAttribute('data-progress-elapsed').replace('%s', elapsed);
                var limitText = element.getAttribute('data-progress-limit-unavailable');
                if (maxExecutionTime !== null) {
                    limitText = maxExecutionTime === 0
                        ? element.getAttribute('data-progress-unlimited')
                        : element.getAttribute('data-progress-limit').replace('%s', maxExecutionTime);
                }
                timerElement.textContent = elapsedText + '；' + limitText;
            }

            renderTimer();
            var timerInterval = window.setInterval(renderTimer, 1000);

            function poll() {
                request = new XMLHttpRequest();
                request.open('GET', endpoint + '?token=' + encodeURIComponent(token), true);
                request.timeout = 10000;
                request.onload = function () {
                    if (stopped) {
                        return;
                    }
                    if (request.status === 200) {
                        try {
                            var result = JSON.parse(request.responseText);
                            renderSteps(result.steps, result.current_step);
                            if (typeof result.max_execution_time === 'number' && result.max_execution_time >= 0 &&
                                result.max_execution_time !== maxExecutionTime) {
                                maxExecutionTime = result.max_execution_time;
                                renderTimer();
                                updateUpgradeDialog();
                            }
                            if (typeof result.message === 'string') {
                                setStatus(result.message);
                                receivedStatus = true;
                            } else if (!receivedStatus && Date.now() - startedAt >= 15000) {
                                setStatus(element.getAttribute('data-progress-error'));
                            }
                        } catch (error) {
                            setStatus(element.getAttribute('data-progress-error'));
                        }
                    } else {
                        setStatus(element.getAttribute('data-progress-error'));
                    }
                    timer = window.setTimeout(poll, 800);
                };
                request.onerror = request.ontimeout = function () {
                    if (!stopped) {
                        setStatus(element.getAttribute('data-progress-error'));
                        timer = window.setTimeout(poll, 2000);
                    }
                };
                request.send();
            }
            poll();
            return function () {
                stopped = true;
                window.clearTimeout(timer);
                window.clearInterval(timerInterval);
                timerElement.remove();
                stepsElement.remove();
                if (request) {
                    request.abort();
                }
            };
        }
    };
}());

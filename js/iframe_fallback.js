(function () {
    'use strict';

    var STORAGE_KEY = 'tad_adm_iframe_blocked';
    var BANNER_ID = 'tad-adm-iframe-fallback-banner';

    function getConfig() {
        var cfg = window.tadAdmIframeFallbackConfig || {};
        return {
            selector: cfg.selector || '.modulesadmin',
            blockedMsg: cfg.blockedMsg || 'This host blocks embedded frames, so this page cannot open in a popup. Please open it in a new tab.',
            openBtn: cfg.openBtn || 'Open in new tab',
            closeBtn: cfg.closeBtn || 'Close'
        };
    }

    function isIframeBlocked() {
        try {
            return window.sessionStorage && window.sessionStorage.getItem(STORAGE_KEY) === '1';
        } catch (e) {
            return false;
        }
    }

    function markIframeBlocked() {
        try {
            if (window.sessionStorage) {
                window.sessionStorage.setItem(STORAGE_KEY, '1');
            }
        } catch (e) {
            // 忽略私密瀏覽或停用 storage 的例外
        }
    }

    function removeBanner() {
        var existing = document.getElementById(BANNER_ID);
        if (existing && existing.parentNode) {
            existing.parentNode.removeChild(existing);
        }
    }

    function closeLightbox() {
        try {
            if (window.TadGLightbox && typeof window.TadGLightbox.close === 'function') {
                window.TadGLightbox.close();
                return;
            }
        } catch (e) {
            // ignore
        }
        try {
            if (window.jQuery && window.jQuery.fancybox && typeof window.jQuery.fancybox.close === 'function') {
                window.jQuery.fancybox.close();
            }
        } catch (e) {
            // ignore
        }
    }

    function showFallbackBanner(targetUrl) {
        removeBanner();
        var cfg = getConfig();

        var overlay = document.createElement('div');
        overlay.id = BANNER_ID;
        overlay.setAttribute('role', 'alertdialog');
        overlay.setAttribute('aria-live', 'assertive');
        overlay.style.cssText = 'position:fixed;top:16px;left:50%;transform:translateX(-50%);z-index:2147483647;max-width:92vw;width:520px;background:#fff;color:#212529;border:1px solid #dc3545;border-radius:8px;box-shadow:0 8px 28px rgba(0,0,0,0.35);padding:16px 20px;font-size:15px;line-height:1.5;';

        var msg = document.createElement('div');
        msg.style.cssText = 'margin-bottom:12px;font-weight:600;color:#842029;';
        msg.textContent = cfg.blockedMsg;
        overlay.appendChild(msg);

        var actions = document.createElement('div');
        actions.style.cssText = 'display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;';

        var openLink = document.createElement('a');
        openLink.href = targetUrl;
        openLink.target = '_blank';
        openLink.rel = 'noopener';
        openLink.className = 'btn btn-primary btn-sm';
        openLink.style.cssText = 'display:inline-block;padding:6px 14px;background:#0d6efd;color:#fff;text-decoration:none;border-radius:4px;font-weight:500;';
        openLink.textContent = cfg.openBtn;
        openLink.addEventListener('click', function () {
            removeBanner();
            window.setTimeout(closeLightbox, 100);
        });
        actions.appendChild(openLink);

        var closeButton = document.createElement('button');
        closeButton.type = 'button';
        closeButton.className = 'btn btn-secondary btn-sm';
        closeButton.style.cssText = 'padding:6px 14px;background:#6c757d;color:#fff;border:0;border-radius:4px;cursor:pointer;';
        closeButton.textContent = cfg.closeBtn;
        closeButton.addEventListener('click', function () {
            removeBanner();
        });
        actions.appendChild(closeButton);

        overlay.appendChild(actions);
        if (document.body) {
            document.body.appendChild(overlay);
        }
    }

    function handleBlockedIframe(targetUrl) {
        markIframeBlocked();

        var popup = null;
        try {
            popup = window.open(targetUrl, '_blank');
        } catch (e) {
            popup = null;
        }

        if (popup && !popup.closed) {
            try {
                popup.focus();
            } catch (e) {
                // ignore
            }
            closeLightbox();
        } else {
            showFallbackBanner(targetUrl);
        }
    }

    function isSameOriginUrl(rawUrl) {
        if (!rawUrl || rawUrl === 'about:blank' || rawUrl.charAt(0) === '#') {
            return false;
        }
        try {
            var parsed = new URL(rawUrl, window.location.href);
            return parsed.origin === window.location.origin && (parsed.protocol === 'http:' || parsed.protocol === 'https:');
        } catch (e) {
            return false;
        }
    }

    function checkFrameLoad(frame) {
        var rawSrc = frame.getAttribute('src') || '';
        if (!isSameOriginUrl(rawSrc)) {
            return;
        }
        var targetUrl = new URL(rawSrc, window.location.href).toString();
        var blocked = false;
        try {
            var doc = frame.contentDocument;
            if (!doc) {
                blocked = true;
            } else {
                var frameHref = '';
                try {
                    frameHref = doc.location ? doc.location.href : '';
                } catch (e) {
                    blocked = true;
                }
                if (!blocked && frameHref === 'about:blank') {
                    blocked = true;
                }
            }
        } catch (error) {
            blocked = true;
        }

        if (blocked && frame.dataset.tadAdmFallbackHandled !== targetUrl) {
            frame.dataset.tadAdmFallbackHandled = targetUrl;
            handleBlockedIframe(targetUrl);
        }
    }

    function attachFrameMonitor(frame) {
        if (!frame || frame.dataset.tadAdmIframeMonitor === '1') {
            return;
        }
        frame.dataset.tadAdmIframeMonitor = '1';
        frame.addEventListener('load', function () {
            checkFrameLoad(frame);
        });
    }

    function scanLightboxFrames() {
        var modals = document.querySelectorAll('#glightbox-body, .fancybox-wrap');
        Array.prototype.forEach.call(modals, function (modal) {
            var frames = modal.querySelectorAll('iframe');
            Array.prototype.forEach.call(frames, attachFrameMonitor);
        });
    }

    // 若已偵測到主機封鎖 iframe，於點擊當下直接以新分頁開啟，避免重複被擋
    document.addEventListener('click', function (event) {
        if (!isIframeBlocked()) {
            return;
        }
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        var cfg = getConfig();
        var link = event.target && typeof event.target.closest === 'function'
            ? event.target.closest('a' + cfg.selector + ':not(.disabled)')
            : null;
        if (!link) {
            return;
        }
        var rawHref = link.getAttribute('href') || '';
        if (!isSameOriginUrl(rawHref)) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        var targetUrl = new URL(rawHref, window.location.href).toString();
        var popup = window.open(targetUrl, '_blank');
        if (!popup || popup.closed) {
            showFallbackBanner(targetUrl);
        }
    }, true);

    if (typeof window.MutationObserver === 'function') {
        var observer = new window.MutationObserver(function () {
            scanLightboxFrames();
        });
        var startObserve = function () {
            if (document.body) {
                observer.observe(document.body, { childList: true, subtree: true });
                scanLightboxFrames();
            }
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', startObserve);
        } else {
            startObserve();
        }
    }
}());

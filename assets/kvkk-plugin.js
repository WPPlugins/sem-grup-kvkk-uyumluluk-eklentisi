(function () {
    if (typeof KVKKPlugin === 'undefined') {
        return;
    }

    function setCookie(name, value, days) {
        var expires = '';
        if (days) {
            var date = new Date();
            date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
            expires = '; expires=' + date.toUTCString();
        }
        document.cookie = name + '=' + (value || '') + expires + '; path=/';
    }

    function getCookie(name) {
        var nameEQ = name + '=';
        var ca = document.cookie.split(';');
        for (var i = 0; i < ca.length; i++) {
            var c = ca[i];
            while (c.charAt(0) === ' ') c = c.substring(1, c.length);
            if (c.indexOf(nameEQ) === 0) return c.substring(nameEQ.length, c.length);
        }
        return null;
    }

    // Rıza olayını sunucuya bildirir; sayfayı/formu asla bekletmez
    // (sendBeacon varsa onu kullanır, yoksa keepalive'lı fetch'e düşer).
    function logConsent(context, extra) {
        if (!KVKKPlugin.ajaxUrl || !KVKKPlugin.nonce) return;

        var body = new URLSearchParams();
        body.set('action', 'kvkk_log_consent');
        body.set('nonce', KVKKPlugin.nonce);
        body.set('context', context);
        for (var key in extra || {}) {
            if (Object.prototype.hasOwnProperty.call(extra, key)) {
                body.set(key, extra[key]);
            }
        }

        if (navigator.sendBeacon) {
            var blob = new Blob([body.toString()], { type: 'application/x-www-form-urlencoded' });
            navigator.sendBeacon(KVKKPlugin.ajaxUrl, blob);
            return;
        }

        try {
            fetch(KVKKPlugin.ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
                keepalive: true,
            });
        } catch (e) {}
    }

    // Kaydedilmiş tercihi cookie'den okur: yeni (kategori bazlı JSON) biçimi
    // dener, olmazsa Legal-3 öncesinden kalma eski 'accepted'/'rejected'
    // string'ini kategorilere çevirir. Hiç karar yoksa null döner.
    function readSavedCategories() {
        var raw = getCookie(KVKKPlugin.cookieName);
        if (!raw) return null;

        if (raw === 'accepted' || raw === 'rejected') {
            var legacy = {};
            (KVKKPlugin.categories || []).forEach(function (cat) {
                var locked = (KVKKPlugin.lockedCategories || []).indexOf(cat) !== -1;
                legacy[cat] = locked || raw === 'accepted';
            });
            return legacy;
        }

        try {
            var parsed = JSON.parse(decodeURIComponent(raw));
            return parsed && typeof parsed === 'object' ? parsed : null;
        } catch (e) {
            return null;
        }
    }

    function defaultCategories() {
        var state = {};
        (KVKKPlugin.categories || []).forEach(function (cat) {
            state[cat] = (KVKKPlugin.lockedCategories || []).indexOf(cat) !== -1;
        });
        return state;
    }

    // Google Consent Mode v2: `window.gtag` sadece GA4 ölçüm kimliği
    // ayarlandığında tanımlıdır (bkz. render_consent_mode_bootstrap() /
    // render_ga4_snippet() — PHP tarafı). Tanımsızsa sessizce hiçbir şey
    // yapmaz.
    function updateConsentMode(state) {
        if (typeof window.gtag !== 'function') return;
        window.gtag('consent', 'update', {
            analytics_storage: state.analytics ? 'granted' : 'denied',
            ad_storage: state.marketing ? 'granted' : 'denied',
            ad_user_data: state.marketing ? 'granted' : 'denied',
            ad_personalization: state.marketing ? 'granted' : 'denied',
        });
    }

    // Rıza verilmeden `<script type="text/plain" data-kvkk-category="...">`
    // olarak basılmış (tarayıcının hiç çalıştırmadığı) script'leri, o kategori
    // için rıza verilince gerçek <script>'e çevirip çalıştırır. Zaten
    // etkinleştirilmiş bir script'e tekrar dokunmaz (data-kvkk-activated).
    function activateGatedScripts(consented) {
        if (!consented) return;
        var nodes = document.querySelectorAll('script[type="text/plain"][data-kvkk-category]');
        nodes.forEach(function (node) {
            var category = node.getAttribute('data-kvkk-category');
            if (!consented[category]) return;

            var replacement = document.createElement('script');
            Array.prototype.forEach.call(node.attributes, function (attr) {
                if (attr.name === 'type' || attr.name === 'data-kvkk-category') return;
                if (attr.name === 'data-kvkk-src') {
                    replacement.src = attr.value;
                    return;
                }
                replacement.setAttribute(attr.name, attr.value);
            });
            if (!node.hasAttribute('data-kvkk-src')) {
                replacement.text = node.text;
            }
            node.parentNode.replaceChild(replacement, node);
        });
    }

    // Harita/video gömmeleri (bkz. includes/class-kvkk-embed-blocker.php):
    // PHP, iframe'in src'sini data-kvkk-src'ye taşıyıp bir yer tutucuyla
    // sarar. İlgili kategoriye rıza varsa src geri konur ve yer tutucu kalkar.
    function activateGatedEmbeds(consented) {
        if (!consented) return;
        var wrappers = document.querySelectorAll('.kvkk-embed[data-kvkk-category]');
        wrappers.forEach(function (wrapper) {
            if (!consented[wrapper.getAttribute('data-kvkk-category')]) return;
            var frame = wrapper.querySelector('iframe[data-kvkk-src]');
            if (frame) {
                frame.setAttribute('src', frame.getAttribute('data-kvkk-src'));
                frame.removeAttribute('data-kvkk-src');
            }
            var placeholder = wrapper.querySelector('.kvkk-embed__placeholder');
            if (placeholder) placeholder.parentNode.removeChild(placeholder);
            wrapper.classList.add('kvkk-embed--active');
        });
    }

    // Bandın kaydetme işlevi (initBanner kurar). Bant kapalıysa null kalır;
    // yer tutucu düğmesi o zaman tercihi doğrudan kendisi yazar.
    var saveChoice = null;

    function applyChoice(state, mode) {
        if (saveChoice) {
            saveChoice(state, mode);
            return;
        }
        setCookie(KVKKPlugin.cookieName, encodeURIComponent(JSON.stringify(state)), KVKKPlugin.expiresDays || 365);
        logConsent('cookie_banner', { categories: JSON.stringify(state), mode: mode });
        activateGatedScripts(state);
        activateGatedEmbeds(state);
        updateConsentMode(state);
    }

    // Yer tutucudaki "İçeriği göster": yalnızca o kategoriye rıza verir,
    // diğer kategorilerdeki mevcut tercihe dokunmaz; rıza günlüğüne düşer.
    function initEmbedPlaceholders() {
        document.addEventListener('click', function (e) {
            var button = e.target.closest ? e.target.closest('.kvkk-embed__button') : null;
            if (!button) return;
            var wrapper = button.closest('.kvkk-embed');
            var category = wrapper ? wrapper.getAttribute('data-kvkk-category') : '';
            if (!category) return;
            var state = readSavedCategories() || defaultCategories();
            state[category] = true;
            applyChoice(state, 'custom');
        });
    }

    function initBanner() {
        var banner = document.getElementById('kvkk-cookie-banner');
        var reopenBtn = document.getElementById('kvkk-cookie-reopen');
        var simpleView = document.getElementById('kvkk-cookie-simple');
        var categoriesView = document.getElementById('kvkk-cookie-categories');
        var acceptBtn = document.getElementById('kvkk-cookie-accept');
        var rejectBtn = document.getElementById('kvkk-cookie-reject');
        var manageBtn = document.getElementById('kvkk-cookie-manage');
        var saveBtn = document.getElementById('kvkk-cookie-save');
        var categoryInputs = banner
            ? banner.querySelectorAll('.kvkk-cookie-category__input')
            : [];

        if (!banner) return;

        function applyToCheckboxes(state) {
            categoryInputs.forEach(function (input) {
                var cat = input.getAttribute('data-kvkk-cat');
                if (input.disabled) return; // kilitli (zorunlu) kategori hep işaretli kalır
                input.checked = !!(state && state[cat]);
            });
        }

        function collectFromCheckboxes() {
            var state = {};
            categoryInputs.forEach(function (input) {
                state[input.getAttribute('data-kvkk-cat')] = input.checked;
            });
            return state;
        }

        function showSimple() {
            if (simpleView) simpleView.hidden = false;
            if (categoriesView) categoriesView.hidden = true;
        }

        function showCategories(prefillState) {
            applyToCheckboxes(prefillState || readSavedCategories() || defaultCategories());
            if (simpleView) simpleView.hidden = true;
            if (categoriesView) categoriesView.hidden = false;
        }

        function openBanner() {
            banner.hidden = false;
            if (reopenBtn) reopenBtn.hidden = true;
        }

        function closeBanner() {
            banner.hidden = true;
            if (reopenBtn) reopenBtn.hidden = false;
        }

        if (readSavedCategories()) {
            closeBanner();
        } else {
            openBanner();
            showSimple();
        }

        function save(state, mode) {
            setCookie(
                KVKKPlugin.cookieName,
                encodeURIComponent(JSON.stringify(state)),
                KVKKPlugin.expiresDays || 365
            );
            closeBanner();
            logConsent('cookie_banner', { categories: JSON.stringify(state), mode: mode });
            // Sayfa yenilenmeden, rıza verildiği an ilgili kategoriye bağlı
            // script'leri çalıştır.
            activateGatedScripts(state);
            activateGatedEmbeds(state);
            updateConsentMode(state);
        }
        saveChoice = save;

        if (acceptBtn) {
            acceptBtn.addEventListener('click', function () {
                var state = {};
                (KVKKPlugin.categories || []).forEach(function (cat) {
                    state[cat] = true;
                });
                save(state, 'accept_all');
            });
        }
        if (rejectBtn) {
            rejectBtn.addEventListener('click', function () {
                save(defaultCategories(), 'reject_all');
            });
        }
        if (manageBtn) {
            manageBtn.addEventListener('click', function () {
                showCategories();
            });
        }
        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                save(collectFromCheckboxes(), 'custom');
            });
        }
        // Karar verildikten sonra kalıcı kalan "Cookie settings" düğmesi:
        // doğrudan kategoriler görünümünü, mevcut tercihle dolu şekilde açar
        // — ziyaretçi zaten bir kez seçim yaptı, tekrar basit ekranı görmek
        // yerine doğrudan neyi değiştireceğini görsün.
        if (reopenBtn) {
            reopenBtn.addEventListener('click', function () {
                openBanner();
                showCategories(readSavedCategories());
            });
        }
    }

    // [kvkk_checkbox] hangi formun içine konduysa (Contact Form 7, özel form,
    // vb.) o formun kendi gönderim akışına müdahale etmeden — sadece bir yan
    // kanal olarak — işaretliyken gönderildiğini günlüğe düşürür.
    function initConsentCheckboxes() {
        var boxes = document.querySelectorAll('.kvkk-consent-checkbox');
        var boundForms = [];

        boxes.forEach(function (box) {
            var form = box.closest('form');
            if (!form || boundForms.indexOf(form) !== -1) return;
            boundForms.push(form);

            form.addEventListener('submit', function () {
                var checked = form.querySelectorAll('.kvkk-consent-checkbox:checked');
                checked.forEach(function (cb) {
                    logConsent('form_checkbox', {
                        label: cb.getAttribute('data-kvkk-label') || '',
                        page_url: window.location.href,
                    });
                });
            });
        });
    }

    // [kvkk_veri_talep_formu] kısa kodunun formu: sayfa yenilenmeden AJAX ile
    // gönderir (sendBeacon değil — burada sunucunun yanıtını okuyup
    // kullanıcıya başarı/hata mesajı göstermemiz gerekiyor).
    function initDataRequestForm() {
        var form = document.getElementById('kvkk-request-form');
        if (!form || !KVKKPlugin.ajaxUrl || !KVKKPlugin.nonce) return;

        var resultEl = document.getElementById('kvkk-request-result');

        form.addEventListener('submit', function (e) {
            e.preventDefault();

            var body = new URLSearchParams();
            body.set('action', 'kvkk_submit_data_request');
            body.set('nonce', KVKKPlugin.nonce);
            Array.prototype.slice.call(form.elements).forEach(function (el) {
                if (el.name) body.set(el.name, el.value);
            });

            var submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;

            fetch(KVKKPlugin.ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
            })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    if (resultEl) {
                        resultEl.hidden = false;
                        if (json && json.success) {
                            resultEl.textContent = KVKKPlugin.requestSuccessText || 'Thank you, your request has been received.';
                            form.reset();
                        } else {
                            resultEl.textContent = (json && json.data && json.data.message) || KVKKPlugin.requestErrorText || 'Something went wrong. Please try again.';
                        }
                    }
                })
                .catch(function () {
                    if (resultEl) {
                        resultEl.hidden = false;
                        resultEl.textContent = KVKKPlugin.requestConnectionErrorText || 'Connection error. Please try again.';
                    }
                })
                .finally(function () {
                    if (submitBtn) submitBtn.disabled = false;
                });
        });
    }

    function init() {
        initBanner();
        initConsentCheckboxes();
        initDataRequestForm();
        initEmbedPlaceholders();
        // Daha önceden verilmiş bir rıza varsa (bu sayfa yüklemesinde banner
        // hiç açılmayacak), ilgili kategorilere bağlı script'leri hemen
        // etkinleştir.
        activateGatedScripts(readSavedCategories());
        activateGatedEmbeds(readSavedCategories());
    }

    if (document.readyState === 'complete' || document.readyState === 'interactive') {
        init();
    } else {
        document.addEventListener('DOMContentLoaded', init);
    }
})();


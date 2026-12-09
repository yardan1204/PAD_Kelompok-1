/* =============================================================================
   campus-space.js — Interaksi ringan form (FE-05)

   Dimuat di dua mode (sama seperti campus-space.css):
   - Mode Vite : di-import oleh resources/js/app.js.
   - Mode CDN  : disisipkan langsung oleh layouts/app.blade.php.
   Karena itu file ini berupa script biasa (tanpa import/export) dan aman bila
   dimuat dua kali.

   Prinsip: progressive enhancement. Tanpa JavaScript, form tetap terkirim dan
   divalidasi oleh atribut HTML5 + FormRequest di server. Script ini hanya:
   - menampilkan pesan validasi berbahasa Indonesia di bawah field (bukan bubble browser),
     lengkap dengan aria-invalid & aria-describedby;
   - memeriksa waktu selesai > waktu mulai          (atribut data-after="id_waktu_mulai");
   - menolak tanggal di hari libur                   (atribut data-operating-days="1,2,..", data-closed-message);
   - menonaktifkan slot jam terisi/lewat di form booking & jadwal ([data-booking-slots] -> rooms.slots);
   - memeriksa peserta <= kapasitas ruang terpilih   (atribut data-capacity-from="id_select_ruang",
                                                      option ruang membawa data-capacity);
   - menolak isian yang hanya berisi spasi            (atribut data-not-blank);
   - merapikan spasi di awal/akhir token QR           (atribut data-trim);
   - memfokuskan field pertama yang ditandai galat oleh server.
   FE-06:
   - konfirmasi sebelum hapus/batal                   (atribut data-confirm="pesan" pada <form>);
   - tombol cetak laporan → window.print()             (atribut data-print, tombol disembunyikan tanpa JS);
   - pembaruan otomatis dashboard yang bisa dijeda     (atribut data-auto-refresh="detik"); refresh ditunda
     saat pengguna sedang mengisi form, tab tidak terlihat, atau dialog cetak terbuka.
     Tanpa JS, <noscript><meta http-equiv="refresh"></noscript> di halaman tetap berlaku.
   PROMPT 2 (layout sidebar):
   - sidebar drawer di layar < 1024px                  ([data-drawer], [data-drawer-open], [data-drawer-close],
                                                      [data-drawer-overlay]; Esc menutup, fokus terkunci);
   - tombol tutup pesan flash                          ([data-dismissible] berisi [data-dismiss]);
   - konfirmasi data-confirm lewat <dialog id="cs-confirm-dialog"> (bukan confirm() bawaan),
     dialog berform sendiri lewat [data-dialog-open="id"] / [data-dialog-close];
   - pratinjau foto ruang sebelum diunggah            (input[data-photo-input] -> img[data-photo-preview]);
   - status loading tombol submit form POST            ("Menyimpan...", nonaktif; teks lain lewat data-loading-text).
   PR 3 (data banyak):
   - combobox pencarian <x-search-combobox>           ([data-search-combobox]; pola ARIA combobox + listbox:
                                                      role, aria-expanded, aria-controls, aria-activedescendant,
                                                      panah/Enter/Esc, klik di luar menutup, aria-live jumlah hasil).
     Sumber data: "rooms" (GET rooms.suggest: saran toleran saat mengetik; saat kosong pencarian terakhir +
     "Semua ruangan" 20 per halaman yang dimuat saat di-scroll),
     "select" (filter lokal opsi <select>, mis. Fasilitas), "booking-rooms" (GET bookings.availability).
     Mode select: <select> asli tetap membawa nilai (data-capacity tetap dipakai cek kapasitas) dan tampil
     lagi sebagai fallback bila data gagal dimuat.
   - <select data-auto-submit> mengirim form terkait saat berubah (kalender, filter Jelajahi Ruangan).
   - form[data-spa-submit] (GET) dimuat lewat navigasi SPA berskeleton; [data-month-form] menggabung Bulan+Tahun
     menjadi month=YYYY-MM; [data-spa-announce] di halaman baru dibacakan lewat aria-live.
   - filter Jelajahi Ruangan diterapkan otomatis (form[data-live-results]): hanya wilayah hasil & opsi faset diganti.
   Inisialisasi: initGlobal() sekali per dokumen (listener document/window & elemen layout: konfirmasi, submit
   loading, drawer, navigasi SPA); initPage(root) saat dimuat dan setelah tiap navigasi SPA (elemen di #main-content,
   aman dipanggil berulang). Event: cs:before-navigate (sebelum konten diganti) & cs:page-load {root} (sesudahnya).
   Script ini TIDAK mengubah status booking apa pun; semua transaksi tetap lewat server.
   ============================================================================= */
(function () {
    'use strict';

    if (window.__campusSpaceInit) {
        return;
    }
    window.__campusSpaceInit = true;

    var MESSAGES = {
        valueMissing: function () { return 'Isian ini wajib diisi.'; },
        typeMismatch: function () { return 'Format isian tidak sesuai.'; },
        badInput: function () { return 'Masukkan nilai yang valid.'; },
        patternMismatch: function (el) { return el.dataset.patternMessage || 'Format isian tidak sesuai.'; },
        tooLong: function (el) { return 'Maksimal ' + el.maxLength + ' karakter.'; },
        tooShort: function (el) { return 'Minimal ' + el.minLength + ' karakter.'; },
        rangeUnderflow: function (el) {
            return el.type === 'datetime-local'
                ? 'Waktu mulai tidak boleh mundur dari hari atau waktu saat ini.'
                : 'Nilai minimal ' + el.min + '.';
        },
        rangeOverflow: function (el) { return 'Nilai maksimal ' + el.max + '.'; },
        stepMismatch: function () { return 'Masukkan bilangan bulat.'; }
    };

    function messageFor(el) {
        if (el.validity.customError) {
            return el.validationMessage;
        }
        for (var key in MESSAGES) {
            if (el.validity[key]) {
                return MESSAGES[key](el);
            }
        }
        return el.validationMessage;
    }

    function setDescribedBy(el, id, add) {
        var ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        ids = ids.filter(function (item) { return item !== id; });
        if (add) {
            ids.push(id);
        }
        if (ids.length) {
            el.setAttribute('aria-describedby', ids.join(' '));
        } else {
            el.removeAttribute('aria-describedby');
        }
    }

    // Pesan galat dari server (<x-field-error>) disembunyikan begitu pengguna mengubah isian,
    // supaya tidak ada dua pesan untuk satu field.
    function hideServerError(el) {
        var serverError = el.id ? document.getElementById(el.id + '-error') : null;
        if (serverError && !serverError.hidden) {
            serverError.hidden = true;
            setDescribedBy(el, serverError.id, false);
            el.removeAttribute('aria-invalid');
        }
    }

    function showError(el) {
        if (!el.id) {
            return;
        }
        hideServerError(el);
        var id = el.id + '-client-error';
        var node = document.getElementById(id);
        if (!node) {
            node = document.createElement('p');
            node.id = id;
            node.className = 'cs-form-error';
            // Urutan konsisten: input → hint → pesan galat.
            var anchor = document.getElementById(el.id + '-error')
                || document.getElementById(el.id + '-hint')
                || document.getElementById(el.id + '-capacity')
                || el;
            anchor.insertAdjacentElement('afterend', node);
        }
        node.textContent = messageFor(el);
        node.hidden = false;
        el.setAttribute('aria-invalid', 'true');
        setDescribedBy(el, id, true);
    }

    function clearError(el) {
        if (!el.id) {
            return;
        }
        var node = document.getElementById(el.id + '-client-error');
        if (node) {
            node.hidden = true;
            node.textContent = '';
        }
        setDescribedBy(el, el.id + '-client-error', false);
        if (!document.getElementById(el.id + '-error') || document.getElementById(el.id + '-error').hidden) {
            el.removeAttribute('aria-invalid');
        }
    }

    function syncRules(form) {
        // Tanggal harus hari operasional (data-operating-days = hari ISO, Senin = 1); pesan dari server (R2).
        form.querySelectorAll('input[data-operating-days]').forEach(function (input) {
            var days = input.dataset.operatingDays.split(',').map(Number);
            var closed = false;
            if (/^\d{4}-\d{2}-\d{2}$/.test(input.value)) {
                var weekday = new Date(input.value + 'T00:00:00').getDay();
                closed = days.indexOf(weekday === 0 ? 7 : weekday) === -1;
            }
            input.setCustomValidity(closed ? (input.dataset.closedMessage || 'Hari ini libur.') : '');
        });

        // Waktu/jam selesai harus setelah mulai (datetime-local & "HH:MM" bisa dibandingkan sebagai teks).
        form.querySelectorAll('[data-after]').forEach(function (end) {
            var start = document.getElementById(end.dataset.after);
            if (!start) {
                return;
            }
            end.min = start.value || '';
            var invalid = start.value && end.value && end.value <= start.value;
            end.setCustomValidity(invalid ? (end.tagName === 'SELECT' ? 'Jam selesai harus setelah jam mulai.' : 'Waktu selesai harus setelah waktu mulai.') : '');
        });

        // Tanggal akhir tidak boleh sebelum tanggal awal (data-min-from = id input tanggal awal, format Y-m-d).
        form.querySelectorAll('[data-min-from]').forEach(function (end) {
            var from = document.getElementById(end.dataset.minFrom);
            var before = from && from.value && end.value && end.value < from.value;
            end.setCustomValidity(before ? 'Tanggal akhir tidak boleh sebelum tanggal awal.' : '');
        });

        // Jumlah peserta tidak boleh melebihi kapasitas ruang terpilih.
        form.querySelectorAll('[data-capacity-from]').forEach(function (input) {
            var select = document.getElementById(input.dataset.capacityFrom);
            var option = select && select.selectedOptions ? select.selectedOptions[0] : null;
            var capacity = option ? Number(option.dataset.capacity || 0) : 0;
            var info = document.getElementById(input.id + '-capacity');
            if (capacity > 0) {
                input.max = String(capacity);
                if (info) {
                    info.textContent = 'Kapasitas ruang terpilih: ' + capacity + ' orang.';
                }
            } else {
                input.removeAttribute('max');
                if (info) {
                    info.textContent = info.dataset.default || '';
                }
            }
            var over = capacity > 0 && input.value !== '' && Number(input.value) > capacity;
            input.setCustomValidity(over ? 'Jumlah peserta melebihi kapasitas ruang (' + capacity + ' orang).' : '');
        });

        // Isian tidak boleh hanya berisi spasi (textarea tidak mendukung atribut pattern).
        form.querySelectorAll('[data-not-blank]').forEach(function (el) {
            var blank = el.value !== '' && el.value.trim() === '';
            el.setCustomValidity(blank ? 'Isian tidak boleh hanya berisi spasi.' : '');
        });
    }

    function revalidate(form) {
        form.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (!el.willValidate || el.dataset.touched !== '1') {
                return;
            }
            if (el.validity.valid) {
                clearError(el);
            } else {
                showError(el);
            }
        });
    }

    function enhanceForm(form) {
        if (form.dataset.validateReady === 'true') {
            return;
        }
        form.dataset.validateReady = 'true';
        var focusPending = false;

        syncRules(form);

        form.addEventListener('input', function (event) {
            hideServerError(event.target);
            syncRules(form);
            revalidate(form);
        });

        form.addEventListener('change', function (event) {
            var el = event.target;
            if (el.matches('[data-trim]') && el.value !== el.value.trim()) {
                el.value = el.value.trim();
            }
            if (el.value !== '') {
                el.dataset.touched = '1';
            }
            syncRules(form);
            revalidate(form);
        });

        // Saat submit diblokir validasi, browser memicu event "invalid" (tidak bubble -> pakai capture).
        // Bubble bawaan browser diganti pesan di bawah field; field pertama yang salah difokuskan.
        form.addEventListener('invalid', function (event) {
            var el = event.target;
            event.preventDefault();
            el.dataset.touched = '1';
            showError(el);
            if (!focusPending) {
                focusPending = true;
                el.focus();
                window.setTimeout(function () { focusPending = false; }, 0);
            }
        }, true);
    }

    // Konfirmasi sebelum aksi destruktif. Server tetap wajib memvalidasi aksi ini.
    // Konfirmasi <form data-confirm="pesan"> memakai <dialog id="cs-confirm-dialog"> (x-confirm-dialog di layout,
    // di luar #main-content). Dipanggil SEKALI (initGlobal) dengan delegasi di document, dan form yang menunggu
    // konfirmasi disimpan di satu tempat (pendingConfirmForm), sehingga tidak ada pengecek dobel setelah navigasi SPA.
    // Browser tanpa dukungan <dialog> jatuh ke window.confirm.
    var pendingConfirmForm = null;

    function submitConfirmed(form) {
        form.dataset.confirmed = 'true';
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    }

    function initConfirm() {
        var dialog = document.getElementById('cs-confirm-dialog');
        var supportsDialog = dialog && typeof dialog.showModal === 'function';

        if (supportsDialog) {
            dialog.addEventListener('close', function () {
                var form = pendingConfirmForm;
                pendingConfirmForm = null;
                if (form && form.isConnected && dialog.returnValue === 'confirm') {
                    submitConfirmed(form);
                }
            });
        }

        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form.matches('form[data-confirm]')) {
                return;
            }
            if (form.dataset.confirmed === 'true') {
                // Pengiriman yang sudah dikonfirmasi: penanda dihapus setelah semua pengecek submit selesai.
                window.setTimeout(function () { delete form.dataset.confirmed; }, 0);
                return;
            }
            event.preventDefault();

            if (!supportsDialog) {
                if (window.confirm(form.dataset.confirm)) {
                    submitConfirmed(form);
                }
                return;
            }

            pendingConfirmForm = form;
            dialog.querySelector('[data-confirm-message]').textContent = form.dataset.confirm;
            dialog.returnValue = '';
            dialog.showModal();
        });
    }

    // Dialog dengan form sendiri (mis. Tolak + alasan): [data-dialog-open="id"] membuka, [data-dialog-close] menutup.
    function initDialogs(root) {
        root.querySelectorAll('[data-dialog-open]').forEach(function (button) {
            var dialog = document.getElementById(button.getAttribute('data-dialog-open'));
            if (!dialog || typeof dialog.showModal !== 'function' || button.dataset.dialogReady === 'true') {
                return;
            }
            button.dataset.dialogReady = 'true';
            button.hidden = false;
            button.addEventListener('click', function () {
                dialog.showModal();
                var field = dialog.querySelector('textarea, input:not([type="hidden"]), select');
                if (field) {
                    field.focus();
                }
            });
        });
        root.querySelectorAll('dialog [data-dialog-close]').forEach(function (button) {
            if (button.dataset.dialogReady === 'true') {
                return;
            }
            button.dataset.dialogReady = 'true';
            button.addEventListener('click', function () {
                button.closest('dialog').close();
            });
        });
    }

    function initPrint(root) {
        root.querySelectorAll('[data-print]').forEach(function (button) {
            if (button.dataset.printReady === 'true') {
                return;
            }
            button.dataset.printReady = 'true';
            button.hidden = false;
            button.addEventListener('click', function () { window.print(); });
        });
    }

    function initAutoRefresh() {
        var root = document.querySelector('[data-auto-refresh]');
        if (!root) {
            return;
        }
        var seconds = Number(root.dataset.autoRefresh) || 30;
        var paused = false;
        var printing = false;
        var dirty = false;
        var status = document.querySelector('[data-refresh-status]');
        var toggle = document.querySelector('[data-refresh-toggle]');

        document.addEventListener('input', function (event) {
            if (event.target.closest('form')) {
                dirty = true;
            }
        });
        window.addEventListener('beforeprint', function () { printing = true; });
        window.addEventListener('afterprint', function () { printing = false; });

        function render() {
            if (status) {
                status.textContent = paused
                    ? 'Pembaruan otomatis dijeda'
                    : 'Live · diperbarui otomatis tiap ' + seconds + ' detik';
            }
            if (toggle) {
                toggle.hidden = false;
                toggle.setAttribute('aria-pressed', paused ? 'true' : 'false');
                toggle.textContent = paused ? 'Lanjutkan pembaruan' : 'Jeda pembaruan';
            }
        }

        function busy() {
            var active = document.activeElement;
            var editing = active && active.closest && active.closest('form') && active.matches('input, select, textarea');
            return paused || printing || dirty || document.hidden || editing;
        }

        function tick() {
            if (busy()) {
                window.setTimeout(tick, seconds * 1000);
                return;
            }
            window.location.reload();
        }

        if (toggle) {
            toggle.addEventListener('click', function () {
                paused = !paused;
                render();
            });
        }
        render();
        window.setTimeout(tick, seconds * 1000);
    }

    // Sidebar sebagai drawer di layar < 1024px: tombol [data-drawer-open] membuka, overlay / Esc /
    // [data-drawer-close] menutup, fokus Tab terkunci di dalam drawer, fokus kembali ke tombol pembuka.
    function initDrawer() {
        var drawer = document.querySelector('[data-drawer]');
        var openButton = document.querySelector('[data-drawer-open]');
        var overlay = document.querySelector('[data-drawer-overlay]');
        if (!drawer || !openButton || !overlay) {
            return;
        }

        var desktop = window.matchMedia('(min-width: 64rem)');
        var focusable = 'a[href], button:not([disabled]), input, select, textarea, [tabindex]:not([tabindex="-1"])';

        // restoreFocus=false saat penutupan dipicu navigasi (fokus pindah ke konten baru, bukan tombol menu).
        function setOpen(open, restoreFocus) {
            drawer.setAttribute('data-open', open ? 'true' : 'false');
            overlay.hidden = !open;
            openButton.setAttribute('aria-expanded', open ? 'true' : 'false');
            document.body.style.overflow = open ? 'hidden' : '';
            if (open) {
                var first = drawer.querySelector(focusable);
                if (first) {
                    first.focus();
                }
            } else if (restoreFocus !== false) {
                openButton.focus();
            }
        }

        function isOpen() {
            return drawer.getAttribute('data-open') === 'true';
        }

        openButton.addEventListener('click', function () { setOpen(true); });
        // Navigasi SPA (klik menu di drawer): tutup drawer & lepas kunci scroll body.
        document.addEventListener('cs:before-navigate', function () {
            if (isOpen()) {
                setOpen(false, false);
            }
        });
        overlay.addEventListener('click', function () { setOpen(false); });
        drawer.querySelectorAll('[data-drawer-close]').forEach(function (button) {
            button.addEventListener('click', function () { setOpen(false); });
        });

        document.addEventListener('keydown', function (event) {
            if (!isOpen() || desktop.matches) {
                return;
            }
            if (event.key === 'Escape') {
                setOpen(false);
                return;
            }
            if (event.key === 'Tab') {
                var items = Array.prototype.filter.call(drawer.querySelectorAll(focusable), function (el) {
                    return el.offsetParent !== null;
                });
                if (!items.length) {
                    return;
                }
                var first = items[0];
                var last = items[items.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        });

        // Saat layar dilebarkan ke desktop, tutup state drawer agar tidak mengunci scroll.
        desktop.addEventListener('change', function (event) {
            if (event.matches && isOpen()) {
                drawer.setAttribute('data-open', 'false');
                overlay.hidden = true;
                openButton.setAttribute('aria-expanded', 'false');
                document.body.style.overflow = '';
            }
        });
    }

    // Tombol × pada pesan flash ([data-dismiss] di dalam [data-dismissible]).
    function initDismiss(root) {
        root.querySelectorAll('[data-dismissible] [data-dismiss]').forEach(function (button) {
            if (button.dataset.dismissReady === 'true') {
                return;
            }
            button.dataset.dismissReady = 'true';
            button.hidden = false;
            button.addEventListener('click', function () {
                var box = button.closest('[data-dismissible]');
                if (box) {
                    box.remove();
                }
            });
        });
    }

    // Pratinjau foto sebelum diunggah: input[data-photo-input] -> img[data-photo-preview] di form yang sama.
    function initPhotoPreview(root) {
        root.querySelectorAll('input[data-photo-input]').forEach(function (input) {
            var preview = input.form && input.form.querySelector('img[data-photo-preview]');
            if (!preview || !window.URL || input.dataset.photoReady === 'true') {
                return;
            }
            input.dataset.photoReady = 'true';
            input.addEventListener('change', function () {
                var file = input.files && input.files[0];
                if (!file || file.type.indexOf('image/') !== 0) {
                    return;
                }
                preview.src = URL.createObjectURL(file);
                preview.alt = 'Pratinjau ' + file.name;
                preview.hidden = false;
            });
        });
    }

    // Cegah kirim ganda: tombol submit form POST dinonaktifkan + teks "Menyimpan..." setelah submit benar-benar
    // berjalan (dicek setelah validasi klien & dialog konfirmasi sempat membatalkannya). Form GET (filter) tidak diubah.
    function initSubmitLoading() {
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') {
                return;
            }
            var button = event.submitter || form.querySelector('[type="submit"]');
            window.setTimeout(function () {
                if (event.defaultPrevented || !button || button.disabled) {
                    return;
                }
                button.dataset.originalHtml = button.innerHTML;
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                button.textContent = button.dataset.loadingText || 'Menyimpan...';
            }, 0);
        });

        // Kembali lewat tombol Back (bfcache): pulihkan tombol agar bisa dipakai lagi.
        window.addEventListener('pageshow', function (event) {
            if (!event.persisted) {
                return;
            }
            document.querySelectorAll('button[aria-busy="true"]').forEach(function (button) {
                button.disabled = false;
                button.removeAttribute('aria-busy');
                if (button.dataset.originalHtml) {
                    button.innerHTML = button.dataset.originalHtml;
                }
            });
        });
    }

    // ===================== Combobox pencarian (komponen <x-search-combobox>) =====================
    // Inti bersama: pola ARIA combobox + listbox (role, aria-expanded, aria-controls, aria-activedescendant),
    // grup opsi, highlight teks cocok, keyboard (↑/↓/Home/End/Enter/Esc/Tab), klik di luar menutup,
    // state "Memuat…"/kosong/galat, request lama dibatalkan (AbortController), jumlah hasil lewat aria-live.
    // Sumber data (data-source) ada di COMBOBOX_SOURCES. Mode select (data-select): <select> asli tetap
    // membawa nilai & validasi, dan menjadi fallback bila JavaScript mati atau data gagal dimuat.

    // Normalisasi pencarian (sama dengan Room::normalizeTerm di server): huruf kecil, tanpa spasi, '-', '.'.
    function normalizeText(text) {
        return String(text == null ? '' : text).toLowerCase().replace(/[\s.\-]+/g, '');
    }

    // Tandai bagian teks yang cocok dengan kata kunci memakai <mark>, toleran terhadap spasi/tanda hubung/titik
    // ("lab101" menandai "LAB-101" di "FTE-LAB-101"). Teks disisipkan sebagai text node (aman dari XSS).
    function appendHighlighted(parent, text, term) {
        text = String(text == null ? '' : text);
        var needle = normalizeText(term);
        var normalized = '';
        var map = [];
        for (var i = 0; i < text.length; i++) {
            if (!/[\s.\-]/.test(text[i])) {
                normalized += text[i].toLowerCase();
                map.push(i);
            }
        }
        var cursor = 0;
        var pos = 0;
        var index = needle ? normalized.indexOf(needle) : -1;
        while (index !== -1) {
            var from = map[index];
            var to = map[index + needle.length - 1] + 1;
            if (from > cursor) {
                parent.appendChild(document.createTextNode(text.slice(cursor, from)));
            }
            var mark = document.createElement('mark');
            mark.className = 'cs-combobox-mark';
            mark.textContent = text.slice(from, to);
            parent.appendChild(mark);
            cursor = to;
            pos = index + needle.length;
            index = normalized.indexOf(needle, pos);
        }
        if (cursor < text.length) {
            parent.appendChild(document.createTextNode(text.slice(cursor)));
        }
    }

    function fetchJson(url, signal) {
        return fetch(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: signal
        }).then(function (res) {
            if (res.ok) {
                return res.json();
            }
            return res.json().catch(function () { return {}; }).then(function (body) {
                var error = new Error(res.status === 422 && body.message ? body.message : 'network');
                error.status = res.status;
                throw error;
            });
        });
    }

    var COMBOBOX_SOURCES = {
        // Jelajahi Ruangan: saran rooms.suggest. Ruangan -> detail ruang, Fasilitas -> isi filter lalu cari,
        // "Cari semua hasil" -> kirim form. Kolom kosong saat fokus -> "Pencarian terakhir" (localStorage, maks. 5).
        rooms: function (cb) {
            var key = cb.box.dataset.recentKey || 'cs-recent-searches';
            var minChars = Number(cb.box.dataset.minChars || 2);

            function recent() {
                try {
                    var saved = JSON.parse(window.localStorage.getItem(key) || '[]');
                    return Array.isArray(saved) ? saved.filter(function (item) { return typeof item === 'string'; }) : [];
                } catch (e) {
                    return [];
                }
            }

            function remember(term) {
                term = String(term || '').trim();
                if (!term) {
                    return;
                }
                var items = recent().filter(function (item) { return item.toLowerCase() !== term.toLowerCase(); });
                items.unshift(term);
                try {
                    window.localStorage.setItem(key, JSON.stringify(items.slice(0, 5)));
                } catch (e) { /* penyimpanan penuh / diblokir: abaikan */ }
            }

            function submit() {
                if (!cb.form) {
                    return;
                }
                if (typeof cb.form.requestSubmit === 'function') {
                    cb.form.requestSubmit();
                } else {
                    remember(cb.input.value);
                    cb.form.submit();
                }
            }

            // Filter lain yang sedang aktif di form (Jenis, Unit, Peserta, Fasilitas) ikut membatasi saran.
            function url(params) {
                if (cb.form) {
                    ['type', 'unit', 'min_capacity', 'facility'].forEach(function (name) {
                        var field = cb.form.elements.namedItem(name);
                        if (field && field.value) {
                            params.set(name, field.value);
                        }
                    });
                }
                return cb.box.dataset.endpoint + '?' + params.toString();
            }

            function roomItem(room, term) {
                return {
                    prefix: room.code,
                    title: room.name,
                    meta: [room.type_label, 'Kapasitas ' + room.capacity, room.unit].filter(Boolean),
                    badge: { text: room.status_label, status: room.status },
                    highlight: term,
                    run: function () { window.location.assign(room.url); }
                };
            }

            // Halaman berikutnya "Semua ruangan" (20 per halaman), dimuat saat daftar di-scroll ke bawah.
            function pager(page) {
                return function (signal) {
                    var params = new URLSearchParams();
                    params.set('page', String(page));
                    return fetchJson(url(params), signal).then(function (body) {
                        return {
                            items: (body.rooms || []).map(function (room) { return roomItem(room, ''); }),
                            loadMore: body.has_more ? pager(page + 1) : null,
                            total: body.total
                        };
                    });
                };
            }

            if (cb.form) {
                cb.form.addEventListener('submit', function () { remember(cb.input.value); });
            }

            return {
                delay: 200,
                openOnFocus: true,
                query: function (term, signal) {
                    if (normalizeText(term).length >= minChars) {
                        var params = new URLSearchParams();
                        params.set('q', term);
                        return fetchJson(url(params), signal).then(function (body) {
                            var rooms = (body.rooms || []).map(function (room) { return roomItem(room, term); });
                            var facilities = (body.facilities || []).map(function (facility) {
                                return {
                                    title: facility.name,
                                    meta: [facility.rooms_count + ' ruangan'],
                                    highlight: term,
                                    run: function () {
                                        var field = cb.form && cb.form.elements.namedItem('facility');
                                        if (field) {
                                            field.value = facility.name;
                                            field.dispatchEvent(new Event('change', { bubbles: true }));
                                        }
                                        cb.input.value = '';
                                        submit();
                                    }
                                };
                            });
                            var all = { title: 'Cari semua hasil untuk ‘' + term + '’', kind: 'all', run: submit };

                            if (!rooms.length && !facilities.length) {
                                return { message: 'Tidak ada ruangan yang cocok.', groups: [{ items: [all] }], announce: 'Tidak ada ruangan yang cocok.' };
                            }
                            return {
                                groups: [{ label: 'Ruangan', items: rooms }, { label: 'Fasilitas', items: facilities }, { items: [all] }],
                                announce: rooms.length + ' ruangan dan ' + facilities.length + ' fasilitas disarankan.'
                            };
                        });
                    }

                    // Kolom kosong / terlalu pendek: pencarian terakhir + semua ruangan yang lolos filter lain.
                    var saved = recent().map(function (item) {
                        return { title: item, kind: 'recent', run: function () { cb.input.value = item; submit(); } };
                    });
                    if (saved.length) {
                        saved.push({
                            title: 'Hapus pencarian terakhir',
                            kind: 'clear',
                            run: function () {
                                try { window.localStorage.removeItem(key); } catch (e) { /* abaikan */ }
                                cb.announce('Pencarian terakhir dihapus.');
                            }
                        });
                    }
                    return pager(1)(signal).then(function (page) {
                        return {
                            message: page.total ? '' : 'Tidak ada ruangan yang cocok dengan filter saat ini.',
                            groups: [
                                { label: 'Pencarian terakhir', items: saved },
                                { label: 'Semua ruangan (' + page.total + ')', items: page.items, loadMore: page.loadMore }
                            ],
                            announce: page.total + ' ruangan tersedia untuk dipilih'
                                + (saved.length ? ', ' + (saved.length - 1) + ' pencarian terakhir.' : '.')
                        };
                    });
                }
            };
        },

        // Dropdown filter yang bisa dicari: menyaring <option> milik <select> di klien.
        select: function (cb) {
            return {
                delay: 0,
                query: function (term) {
                    // Teks input = pilihan saat ini -> tampilkan semua opsi.
                    var needle = term === cb.labelOf(cb.selectedOption()) ? '' : normalizeText(term);
                    var items = Array.prototype.filter.call(cb.select.options, function (option) {
                        return !needle || normalizeText(option.text).indexOf(needle) !== -1;
                    }).map(function (option) {
                        return {
                            title: option.text.trim(),
                            disabled: option.disabled,
                            selected: option.value === cb.select.value,
                            highlight: needle,
                            run: function () { cb.setSelect(option.value); }
                        };
                    });
                    return items.length
                        ? { groups: [{ items: items }], announce: items.length + ' pilihan.' }
                        : { message: 'Tidak ada pilihan yang cocok.', announce: 'Tidak ada pilihan yang cocok.' };
                },
                onBlur: function () { cb.syncFromSelect(); }
            };
        },

        // Form peminjaman: ruang dari bookings.availability (q, start, end), ruang tersedia diutamakan; ruang
        // perawatan tidak dikirim server. data-capacity di <option> tetap dipakai cek kapasitas.
        // Slot = Tanggal (data-date) + Jam mulai/selesai (data-start/data-end, "HH:MM").
        'booking-rooms': function (cb) {
            var date = document.getElementById(cb.box.dataset.date);
            var start = document.getElementById(cb.box.dataset.start);
            var end = document.getElementById(cb.box.dataset.end);

            function slot() {
                // "HH:MM" bisa dibandingkan sebagai teks; slot hanya dikirim bila lengkap & valid.
                return date && start && end && date.value && start.value && end.value && end.value > start.value
                    ? { start: date.value + 'T' + start.value, end: date.value + 'T' + end.value }
                    : null;
            }

            function describe(room) {
                return room.code + ' — ' + room.name + ' (' + room.availability_label.toLowerCase() + ')';
            }

            function choose(room) {
                var option = Array.prototype.find.call(cb.select.options, function (o) { return o.value === String(room.id); });
                if (!option) {
                    option = document.createElement('option');
                    option.value = String(room.id);
                    option.textContent = room.code + ' — ' + room.name;
                    cb.select.appendChild(option);
                }
                // Opsi yang dinonaktifkan server tidak diaktifkan kembali (dulu: option.disabled = false, R5).
                if (option.disabled) {
                    cb.announce(room.code + ' tidak dapat dipilih.');
                    return;
                }
                option.dataset.capacity = String(room.capacity);
                option.dataset.label = room.code + ' — ' + room.name;
                cb.setSelect(option.value);
                cb.announce('Terpilih: ' + describe(room) + '.');
            }

            [date, start, end].forEach(function (field) {
                if (field) {
                    field.addEventListener('change', function () { cb.refresh(false); });
                }
            });

            return {
                init: function () {
                    // Form edit / old() / ?room_id: tampilkan status ketersediaan ruang terpilih sejak awal.
                    if (cb.select.value) {
                        cb.refresh(false);
                    }
                },
                query: function (term, signal) {
                    var params = new URLSearchParams();
                    var range = slot();
                    if (term && term !== cb.labelOf(cb.selectedOption())) {
                        params.set('q', term);
                    }
                    if (range) {
                        params.set('start', range.start);
                        params.set('end', range.end);
                    }

                    return fetchJson(cb.box.dataset.endpoint + '?' + params.toString(), signal).then(function (body) {
                        var rooms = body.data || [];
                        var current = rooms.filter(function (room) { return String(room.id) === cb.select.value; })[0];
                        var text = rooms.length
                            ? rooms.length + ' ruang ditemukan' + (body.meta && body.meta.slot_checked
                                ? ', ' + body.meta.available + ' tersedia pada slot terpilih.'
                                : '. Isi tanggal & jam untuk cek ketersediaan.')
                            : 'Tidak ada ruang yang cocok. Ubah kata kunci.';

                        return {
                            message: rooms.length ? '' : 'Tidak ada ruang yang cocok.',
                            groups: [{
                                items: rooms.map(function (room) {
                                    return {
                                        prefix: room.code,
                                        title: room.name,
                                        meta: ['Kapasitas ' + room.capacity, room.type_label, room.unit, room.building].filter(Boolean),
                                        badge: { text: room.availability_label, status: room.availability },
                                        selected: String(room.id) === cb.select.value,
                                        highlight: params.get('q') || '',
                                        run: function () { choose(room); }
                                    };
                                })
                            }],
                            announce: current ? 'Terpilih: ' + describe(current) + '. ' + text : text
                        };
                    });
                },
                onError: function (error) {
                    if (error.status === 422) {
                        return { message: error.message, error: true, announce: error.message };
                    }
                    // Pencarian gagal: kembalikan <select> asli agar pengajuan tetap bisa dilakukan.
                    cb.restoreSelect();
                    return null;
                },
                onBlur: function () { cb.syncFromSelect(); }
            };
        }
    };

    function setupCombobox(box) {
        var factory = COMBOBOX_SOURCES[box.dataset.source];
        var input = box.querySelector('[data-combobox-input]');
        var list = box.querySelector('[data-combobox-list]');
        var live = box.querySelector('[data-combobox-live]');
        var ui = box.querySelector('[data-combobox-ui]');
        var select = box.dataset.select ? document.getElementById(box.dataset.select) : null;
        if (box.dataset.enhanced === 'true' || !factory || !input || !list || (box.dataset.select && !select) || !window.fetch) {
            return;
        }
        box.dataset.enhanced = 'true';

        var items = [];
        var active = -1;
        var timer = null;
        var request = null;
        var requestId = 0;

        var cb = {
            box: box,
            input: input,
            select: select,
            form: input.form || box.closest('form'),
            announce: function (text) {
                if (live) {
                    live.textContent = text || '';
                }
            },
            refresh: function (openAfter) { load(openAfter); },
            selectedOption: function () {
                return select && select.value !== '' && select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;
            },
            labelOf: function (option) {
                if (!option) {
                    return '';
                }
                return option.dataset.label !== undefined ? option.dataset.label : option.textContent.trim();
            },
            syncFromSelect: function () { input.value = cb.labelOf(cb.selectedOption()); },
            setSelect: function (value) {
                select.value = value;
                // Picu listener form (cek kapasitas, sembunyikan galat server) seperti memilih <select> biasa.
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
                cb.syncFromSelect();
            },
            restoreSelect: function () {
                if (ui) {
                    ui.hidden = true;
                }
                select.classList.remove('sr-only');
                select.removeAttribute('tabindex');
                select.removeAttribute('aria-hidden');
                var label = document.querySelector('label[for="' + input.id + '"]');
                if (label) {
                    label.htmlFor = select.id;
                }
                cb.announce('');
            }
        };

        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('autocomplete', 'off');
        list.setAttribute('role', 'listbox');

        if (select) {
            // <select> tetap di form (nilai + validasi), tetapi disembunyikan dari pengguna.
            if (ui) {
                ui.hidden = false;
            }
            select.classList.add('sr-only');
            select.setAttribute('tabindex', '-1');
            select.setAttribute('aria-hidden', 'true');
            var selectLabel = document.querySelector('label[for="' + select.id + '"]');
            if (selectLabel) {
                selectLabel.htmlFor = input.id;
            }
            // Fokus/galat validasi pada <select> dialihkan ke input pencarian.
            select.addEventListener('focus', function () {
                if (!ui || !ui.hidden) {
                    input.focus();
                }
            });
            select.addEventListener('change', function () { cb.syncFromSelect(); });
            var mirror = function () {
                ['aria-invalid', 'aria-describedby'].forEach(function (name) {
                    if (select.hasAttribute(name)) {
                        input.setAttribute(name, select.getAttribute(name));
                    } else if (name === 'aria-invalid') {
                        input.removeAttribute(name);
                    }
                });
            };
            mirror();
            if (window.MutationObserver) {
                new MutationObserver(mirror).observe(select, { attributes: true, attributeFilter: ['aria-invalid', 'aria-describedby'] });
            }
            cb.syncFromSelect();
        }

        var label = document.querySelector('label[for="' + input.id + '"]');
        if (label) {
            label.id = label.id || input.id + '-label';
            list.setAttribute('aria-labelledby', label.id);
        }

        var source = factory(cb);

        function setActive(index) {
            active = index;
            items.forEach(function (item, i) {
                item.el.dataset.active = i === index ? 'true' : 'false';
            });
            if (index >= 0 && items[index]) {
                input.setAttribute('aria-activedescendant', items[index].el.id);
                items[index].el.scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function setOpen(open) {
            list.hidden = !open || !list.childElementCount;
            input.setAttribute('aria-expanded', list.hidden ? 'false' : 'true');
            if (list.hidden) {
                setActive(-1);
            }
        }

        // Grup yang masih punya halaman berikutnya (mis. "Semua ruangan"): dimuat saat daftar di-scroll ke bawah
        // atau saat panah bawah mencapai opsi terakhir.
        var paging = null;

        function addOption(container, item) {
            var index = items.length;
            var el = document.createElement('div');
            el.id = list.id + '-option-' + index;
            el.className = 'cs-combobox-option';
            el.setAttribute('role', 'option');
            el.setAttribute('aria-selected', item.selected ? 'true' : 'false');
            if (item.disabled) {
                el.setAttribute('aria-disabled', 'true');
            }
            if (item.kind) {
                el.dataset.kind = item.kind;
            }

            var title = document.createElement('span');
            title.className = 'cs-combobox-option-title';
            if (item.prefix) {
                var code = document.createElement('span');
                code.className = 'cs-code';
                appendHighlighted(code, item.prefix, item.highlight);
                title.appendChild(code);
                title.appendChild(document.createTextNode(' '));
            }
            appendHighlighted(title, item.title, item.highlight);
            el.appendChild(title);

            if (item.meta && item.meta.length) {
                var meta = document.createElement('span');
                meta.className = 'cs-combobox-option-meta';
                appendHighlighted(meta, item.meta.join(' · '), item.highlight);
                el.appendChild(meta);
            }
            if (item.badge && item.badge.text) {
                var badge = document.createElement('span');
                badge.className = 'cs-combobox-option-status';
                badge.dataset.status = item.badge.status || '';
                badge.textContent = item.badge.text;
                el.appendChild(badge);
            }

            el.addEventListener('click', function () { choose(index); });
            item.el = el;
            items.push(item);
            container.appendChild(el);
        }

        function render(result) {
            list.innerHTML = '';
            items = [];
            paging = null;
            setActive(-1);
            if (!result) {
                return;
            }
            if (result.message) {
                var message = document.createElement('div');
                message.className = 'cs-combobox-message';
                message.setAttribute('role', 'presentation');
                if (result.error) {
                    message.dataset.tone = 'error';
                }
                message.textContent = result.message;
                list.appendChild(message);
            }
            (result.groups || []).forEach(function (group, g) {
                if (!group.items || !group.items.length) {
                    return;
                }
                var container = list;
                if (group.label) {
                    container = document.createElement('div');
                    container.setAttribute('role', 'group');
                    var heading = document.createElement('div');
                    heading.id = list.id + '-group-' + g;
                    heading.className = 'cs-combobox-group';
                    heading.setAttribute('role', 'presentation');
                    heading.textContent = group.label;
                    container.setAttribute('aria-labelledby', heading.id);
                    container.appendChild(heading);
                    list.appendChild(container);
                }
                group.items.forEach(function (item) { addOption(container, item); });
                if (group.loadMore) {
                    paging = { container: container, loadMore: group.loadMore, busy: false };
                }
            });
        }

        function loadMore() {
            if (!paging || paging.busy || list.hidden) {
                return;
            }
            var state = paging;
            state.busy = true;
            var indicator = document.createElement('div');
            indicator.className = 'cs-combobox-message';
            indicator.setAttribute('role', 'presentation');
            indicator.textContent = 'Memuat ruangan lainnya…';
            state.container.appendChild(indicator);

            state.loadMore(request ? request.signal : undefined).then(function (page) {
                indicator.remove();
                if (paging !== state) {
                    return;
                }
                page.items.forEach(function (item) { addOption(state.container, item); });
                state.loadMore = page.loadMore;
                state.busy = false;
                if (!page.loadMore) {
                    paging = null;
                }
                cb.announce(page.items.length + ' ruangan lainnya dimuat.');
            }).catch(function (error) {
                indicator.textContent = error.name === 'AbortError' ? '' : 'Gagal memuat ruangan lainnya. Gulir lagi untuk mencoba.';
                state.busy = false;
            });
        }

        list.addEventListener('scroll', function () {
            if (list.scrollTop + list.clientHeight >= list.scrollHeight - 48) {
                loadMore();
            }
        });

        function show(result, openAfter) {
            var wasOpen = !list.hidden;
            render(result);
            setOpen((openAfter || wasOpen) && document.activeElement === input);
            cb.announce(result ? (result.announce || result.message || '') : '');
        }

        function load(openAfter) {
            window.clearTimeout(timer);
            if (request) {
                request.abort();
            }
            request = window.AbortController ? new AbortController() : null;
            var id = ++requestId;
            var out = source.query(input.value.trim(), request ? request.signal : undefined);

            if (!out || typeof out.then !== 'function') {
                show(out, openAfter);
                return;
            }
            show({ message: 'Memuat…', announce: 'Memuat…' }, openAfter);
            out.then(function (result) {
                if (id === requestId) {
                    show(result, openAfter);
                }
            }).catch(function (error) {
                if (error.name === 'AbortError' || id !== requestId) {
                    return;
                }
                var fallback = source.onError
                    ? source.onError(error)
                    : { message: 'Gagal memuat saran. Periksa koneksi lalu coba lagi.', error: true };
                show(fallback, openAfter);
            });
        }

        function choose(index) {
            var item = items[index];
            if (!item) {
                return;
            }
            if (item.disabled) {
                cb.announce(item.disabledMessage || 'Pilihan ini tidak tersedia.');
                return;
            }
            setOpen(false);
            item.run();
        }

        input.addEventListener('input', function () {
            window.clearTimeout(timer);
            var delay = source.delay === undefined ? 250 : source.delay;
            timer = window.setTimeout(function () { load(true); }, delay);
        });

        input.addEventListener('focus', function () {
            if (source.openOnFocus && list.hidden) {
                load(true);
            }
        });

        input.addEventListener('click', function () {
            if (list.hidden) {
                load(true);
            }
        });

        input.addEventListener('keydown', function (event) {
            var open = !list.hidden;
            switch (event.key) {
                case 'ArrowDown':
                    event.preventDefault();
                    if (!open) {
                        load(true);
                    } else if (items.length) {
                        if (active >= items.length - 2) {
                            loadMore();
                        }
                        setActive(Math.min(active + 1, items.length - 1));
                    }
                    break;
                case 'ArrowUp':
                    if (open && items.length) {
                        event.preventDefault();
                        setActive(Math.max(active - 1, 0));
                    }
                    break;
                case 'Home':
                case 'End':
                    if (open && items.length) {
                        event.preventDefault();
                        setActive(event.key === 'Home' ? 0 : items.length - 1);
                    }
                    break;
                case 'Enter':
                    if (open && active >= 0) {
                        event.preventDefault();
                        choose(active);
                    } else {
                        // Tanpa opsi aktif: Enter mengirim form seperti input biasa.
                        setOpen(false);
                    }
                    break;
                case 'Escape':
                    if (open) {
                        event.preventDefault();
                        setOpen(false);
                    }
                    break;
                case 'Tab':
                    setOpen(false);
                    break;
            }
        });

        // Klik opsi/daftar tidak memindahkan fokus dari input, jadi blur berarti fokus benar-benar pindah.
        list.addEventListener('mousedown', function (event) { event.preventDefault(); });
        input.addEventListener('blur', function () {
            setOpen(false);
            if (source.onBlur) {
                source.onBlur();
            }
        });
        document.addEventListener('mousedown', function (event) {
            if (box.isConnected && !box.contains(event.target)) {
                setOpen(false);
            }
        });

        if (source.init) {
            source.init();
        }
    }

    // Jelajahi Ruangan (form[data-live-results="<id wilayah>"]): filter diterapkan otomatis tanpa tombol.
    // Hanya wilayah hasil ([data-live-region]: jumlah, chip, grid, paginasi) serta opsi faset & batas Peserta yang
    // diganti dari halaman hasil render server, sehingga bar filter (fokus & posisi kursor) tetap utuh.
    // Dropdown -> pushState (bisa Back); mengetik -> replaceState. Permintaan lama dibatalkan (AbortController).
    function initLiveResults(root) {
        root.querySelectorAll('form[data-live-results]').forEach(function (form) {
            if (form.dataset.liveReady === 'true' || !window.fetch || !window.DOMParser) {
                return;
            }
            form.dataset.liveReady = 'true';
            var regionId = form.dataset.liveResults;
            var announce = form.querySelector('[data-live-announce]');
            var timer = null;
            var controller = null;

            function targetUrl() {
                var params = new URLSearchParams();
                new FormData(form).forEach(function (value, key) {
                    if (String(value).trim() !== '') {
                        params.append(key, value);
                    }
                });
                var query = params.toString();
                return form.action.split('?')[0] + (query ? '?' + query : '');
            }

            function syncField(field, fresh, attributes) {
                attributes.forEach(function (name) {
                    if (fresh.hasAttribute(name)) {
                        field.setAttribute(name, fresh.getAttribute(name));
                    } else {
                        field.removeAttribute(name);
                    }
                });
            }

            function apply(mode) {
                window.clearTimeout(timer);
                var url = targetUrl();
                if (url === window.location.href.split('#')[0] && mode !== 'force') {
                    return;
                }
                if (controller) {
                    controller.abort();
                }
                controller = new AbortController();
                var region = document.getElementById(regionId);
                if (region) {
                    region.setAttribute('aria-busy', 'true');
                }

                fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: controller.signal
                }).then(function (res) {
                    if (!res.ok || res.redirected) {
                        throw new Error('reload');
                    }
                    return res.text();
                }).then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var fresh = doc.getElementById(regionId);
                    var current = document.getElementById(regionId);
                    if (!fresh || !current) {
                        throw new Error('reload');
                    }
                    current.innerHTML = fresh.innerHTML;
                    current.setAttribute('aria-busy', 'false');
                    initPage(current);

                    // Opsi faset (jumlah per opsi, opsi 0 nonaktif) & batas Peserta mengikuti render server;
                    // nilai yang sedang dipilih/diketik tidak disentuh.
                    form.querySelectorAll('select[data-facet]').forEach(function (select) {
                        var next = doc.getElementById(select.id);
                        if (next) {
                            var value = select.value;
                            select.innerHTML = next.innerHTML;
                            select.value = value;
                        }
                    });
                    form.querySelectorAll('[data-facet-capacity]').forEach(function (field) {
                        var next = doc.getElementById(field.id);
                        if (next) {
                            syncField(field, next, ['max', 'placeholder']);
                        }
                    });

                    if (mode === 'push') {
                        window.history.pushState({ url: url }, '', url);
                    } else {
                        window.history.replaceState({ url: url }, '', url);
                    }
                    var parsed = new URL(url, window.location.origin);
                    lastPage = parsed.pathname + parsed.search;

                    var heading = current.querySelector('[data-spa-announce]');
                    if (announce && heading) {
                        announce.textContent = heading.textContent.replace(/\s+/g, ' ').trim();
                    }
                }).catch(function (error) {
                    if (error.name === 'AbortError') {
                        return;
                    }
                    window.location.href = url; // galat/redirect validasi: muat penuh agar pesan server tampil
                });
            }

            function schedule(mode) {
                window.clearTimeout(timer);
                timer = window.setTimeout(function () { apply(mode); }, 500);
            }

            // Jenis, Unit, Fasilitas (select di balik combobox) -> langsung; Peserta -> saat change.
            form.addEventListener('change', function (event) {
                var field = event.target;
                if (field.matches('select[name]')) {
                    apply('push');
                } else if (field.name === 'min_capacity') {
                    apply('replace');
                }
            });

            // Mengetik Peserta / kata kunci -> jeda ±500 ms (kata kunci kosong atau >= 2 karakter).
            form.addEventListener('input', function (event) {
                var field = event.target;
                if (field.name === 'min_capacity') {
                    schedule('replace');
                } else if (field.name === 'q') {
                    // Minimal karakter = data-min-chars combobox (RoomSuggestRequest::MIN_CHARS).
                    var box = field.closest('[data-min-chars]');
                    var minChars = box ? Number(box.dataset.minChars) : 2;
                    var length = normalizeText(field.value).length;
                    if (length === 0 || length >= minChars) {
                        schedule('replace');
                    } else {
                        window.clearTimeout(timer);
                    }
                }
            });

            // Enter / "Cari semua hasil" / tombol <noscript>: terapkan tanpa memuat ulang halaman.
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                apply('push');
            });
        });
    }

    function initSearchComboboxes(root) {
        root.querySelectorAll('[data-search-combobox]').forEach(setupCombobox);
    }

    // form[data-spa-submit] (GET): query string rapi — kolom kosong tidak ikut, dan pada [data-month-form]
    // dropdown Bulan (m) + Tahun (y) digabung menjadi month=YYYY-MM (URL bisa dibagikan). Tanpa JS, server
    // tetap menerima m & y.
    function initFormQuery(root) {
        root.querySelectorAll('form[data-spa-submit]').forEach(function (form) {
            if (form.dataset.formQueryReady === 'true') {
                return;
            }
            form.dataset.formQueryReady = 'true';
            form.addEventListener('formdata', function (event) {
                var data = event.formData;
                var entries = [];
                data.forEach(function (value, key) { entries.push([key, value]); });
                var month = null;
                if (form.hasAttribute('data-month-form') && data.get('m') && data.get('y')) {
                    month = data.get('y') + '-' + String(data.get('m')).padStart(2, '0');
                }
                entries.forEach(function (entry) { data.delete(entry[0]); });
                if (month) {
                    data.append('month', month);
                }
                entries.forEach(function (entry) {
                    if (entry[1] === '' || (month && (entry[0] === 'm' || entry[0] === 'y'))) {
                        return;
                    }
                    data.append(entry[0], entry[1]);
                });
            });
        });
    }

    // <select data-auto-submit>: kirim form terkait (atribut form="..") saat pilihan berubah (mis. urutan ruang).
    // Tanpa JS, pengguna menekan tombol kirim form seperti biasa.
    // [data-auto-submit] mengirim form saat berubah. data-auto-submit-delay (ms): tunggu sampai pengguna berhenti
    // mengetik (input tanggal memicu change per bagian tanggal). requestSubmit menjalankan validasi form lebih dulu,
    // jadi isian tidak valid tidak dikirim dan pesannya tampil di bawah field (form[data-cs-validate]).
    function initAutoSubmit(root) {
        root.querySelectorAll('[data-auto-submit]').forEach(function (field) {
            if (field.dataset.autoSubmitReady === 'true' || !field.form) {
                return;
            }
            field.dataset.autoSubmitReady = 'true';
            var timer = null;
            var send = function () {
                if (!field.isConnected) {
                    return;
                }
                if (typeof field.form.requestSubmit === 'function') {
                    field.form.requestSubmit();
                } else if (field.form.checkValidity()) {
                    field.form.submit();
                }
            };
            field.addEventListener('change', function () {
                var delay = Number(field.dataset.autoSubmitDelay || 0);
                window.clearTimeout(timer);
                if (delay > 0) {
                    timer = window.setTimeout(send, delay);
                } else {
                    send();
                }
            });
        });
    }

    // Deteksi koneksi jaringan lambat & kontrol affordance skeleton loading
    function initNetworkAwareSkeleton() {
        var conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;

        function isSlowNetwork() {
            if (!conn) {
                return false;
            }
            var isSlowType = conn.effectiveType === 'slow-2g' || conn.effectiveType === '2g' || conn.effectiveType === '3g';
            var isLowBandwidth = typeof conn.downlink === 'number' && conn.downlink < 1.5;
            var isHighLatency = typeof conn.rtt === 'number' && conn.rtt > 500;
            var isSaveData = Boolean(conn.saveData);

            return isSlowType || isLowBandwidth || isHighLatency || isSaveData;
        }

        function updateNetworkState() {
            var slow = isSlowNetwork();
            if (slow) {
                document.documentElement.classList.add('cs-slow-network');
                document.querySelectorAll('[data-skeleton-container]').forEach(function (el) {
                    el.classList.add('is-skeleton-active');
                });
            } else {
                document.documentElement.classList.remove('cs-slow-network');
                document.querySelectorAll('[data-skeleton-container]').forEach(function (el) {
                    el.classList.remove('is-skeleton-active');
                });
            }
        }

        if (conn) {
            updateNetworkState();
            conn.addEventListener('change', updateNetworkState);
        }
    }

    // SPA-Like Navigation with Contextual Skeleton Transitions
    // path+query halaman yang sedang tampil (navigasi SPA & hasil live), untuk membedakan Back yang hanya
    // berganti hash dari Back yang perlu memuat halaman.
    var lastPage = window.location.pathname + window.location.search;

    function initSpaNavigation() {
        if (window.__csSpaInit) {
            return;
        }
        window.__csSpaInit = true;

        function getSkeletonHtml(url) {
            var path = '';
            try {
                path = new URL(url, window.location.origin).pathname;
            } catch (e) {
                path = url;
            }

            // Halaman Jelajahi / Kelola Ruangan
            if (path.indexOf('/rooms') !== -1 && path.indexOf('/create') === -1 && path.indexOf('/edit') === -1) {
                return '<div class="cs-skeleton-page" role="status" aria-busy="true" aria-live="polite">' +
                    '<span class="sr-only">Memuat data ruangan dari database...</span>' +
                    '<div class="flex flex-col gap-2">' +
                        '<div class="cs-skeleton cs-skeleton-title" style="width: 240px; height: 2rem;"></div>' +
                        '<div class="cs-skeleton cs-skeleton-text" style="width: 380px;"></div>' +
                    '</div>' +
                    '<div class="cs-skeleton-card flex items-center justify-between gap-4 p-4">' +
                        '<div class="cs-skeleton cs-skeleton-btn" style="width: 160px;"></div>' +
                        '<div class="flex gap-2">' +
                            '<div class="cs-skeleton cs-skeleton-badge"></div>' +
                            '<div class="cs-skeleton cs-skeleton-badge"></div>' +
                        '</div>' +
                    '</div>' +
                    '<div class="cs-skeleton-grid">' +
                        [1, 2, 3, 4, 5, 6].map(function () {
                            return '<div class="cs-skeleton-card flex flex-col gap-3">' +
                                '<div class="cs-skeleton" style="height: 180px; width: 100%; border-radius: 0.5rem;"></div>' +
                                '<div class="flex items-center justify-between mt-2">' +
                                    '<div class="cs-skeleton cs-skeleton-title" style="width: 60%; height: 1.25rem;"></div>' +
                                    '<div class="cs-skeleton cs-skeleton-badge"></div>' +
                                '</div>' +
                                '<div class="cs-skeleton cs-skeleton-text" style="width: 80%;"></div>' +
                                '<div class="cs-skeleton cs-skeleton-text-sm" style="width: 50%;"></div>' +
                                '<div class="flex items-center justify-between mt-2 pt-2 border-t border-slate-100">' +
                                    '<div class="cs-skeleton cs-skeleton-text-sm" style="width: 70px;"></div>' +
                                    '<div class="cs-skeleton cs-skeleton-btn" style="width: 90px; height: 2rem;"></div>' +
                                '</div>' +
                            '</div>';
                        }).join('') +
                    '</div>' +
                '</div>';
            }

            // Halaman Dashboard
            if (path === '/dashboard' || path === '/') {
                return '<div class="cs-skeleton-page" role="status" aria-busy="true" aria-live="polite">' +
                    '<span class="sr-only">Memuat data dashboard dari database...</span>' +
                    '<div class="flex flex-col gap-2">' +
                        '<div class="cs-skeleton cs-skeleton-title" style="width: 260px; height: 2rem;"></div>' +
                        '<div class="cs-skeleton cs-skeleton-text" style="width: 420px;"></div>' +
                    '</div>' +
                    '<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">' +
                        [1, 2, 3, 4].map(function () {
                            return '<div class="cs-skeleton-card p-5 relative">' +
                                '<div class="cs-skeleton cs-skeleton-text-sm" style="width: 50%;"></div>' +
                                '<div class="cs-skeleton cs-skeleton-title mt-3" style="width: 35%; height: 2.25rem;"></div>' +
                                '<div class="cs-skeleton cs-skeleton-avatar absolute top-5 right-5" style="width: 2.5rem; height: 2.5rem;"></div>' +
                            '</div>';
                        }).join('') +
                    '</div>' +
                    '<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">' +
                        '<div class="lg:col-span-2 cs-skeleton-table-wrapper">' +
                            '<div class="flex justify-between items-center mb-4">' +
                                '<div class="cs-skeleton cs-skeleton-title" style="width: 180px; height: 1.25rem;"></div>' +
                                '<div class="cs-skeleton cs-skeleton-badge"></div>' +
                            '</div>' +
                            [1, 2, 3, 4].map(function () {
                                return '<div class="cs-skeleton-table-row">' +
                                    '<div class="cs-skeleton cs-skeleton-avatar" style="width: 2rem; height: 2rem;"></div>' +
                                    '<div class="flex-1 flex flex-col gap-1">' +
                                        '<div class="cs-skeleton cs-skeleton-text" style="width: 70%;"></div>' +
                                        '<div class="cs-skeleton cs-skeleton-text-sm" style="width: 40%;"></div>' +
                                    '</div>' +
                                    '<div class="cs-skeleton cs-skeleton-badge"></div>' +
                                '</div>';
                            }).join('') +
                        '</div>' +
                        '<div class="cs-skeleton-table-wrapper">' +
                            '<div class="cs-skeleton cs-skeleton-title mb-4" style="width: 140px; height: 1.25rem;"></div>' +
                            '<div class="cs-skeleton" style="height: 140px; width: 100%; border-radius: 0.5rem; margin-bottom: 1rem;"></div>' +
                            '<div class="cs-skeleton cs-skeleton-text" style="width: 90%;"></div>' +
                            '<div class="cs-skeleton cs-skeleton-text" style="width: 75%;"></div>' +
                        '</div>' +
                    '</div>' +
                '</div>';
            }

            // Halaman Jadwal, Peminjaman, Utilisasi, Pengguna, Unit (Tabel / Rekap)
            return '<div class="cs-skeleton-page" role="status" aria-busy="true" aria-live="polite">' +
                '<span class="sr-only">Memuat data live dari database...</span>' +
                '<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">' +
                    '<div class="flex flex-col gap-2">' +
                        '<div class="cs-skeleton cs-skeleton-title" style="width: 220px; height: 2rem;"></div>' +
                        '<div class="cs-skeleton cs-skeleton-text" style="width: 360px;"></div>' +
                    '</div>' +
                    '<div class="flex gap-2">' +
                        '<div class="cs-skeleton cs-skeleton-btn" style="width: 120px;"></div>' +
                    '</div>' +
                '</div>' +
                '<div class="cs-skeleton-card flex items-center justify-between gap-4 p-4">' +
                    '<div class="cs-skeleton cs-skeleton-text" style="width: 250px; height: 1.5rem;"></div>' +
                    '<div class="flex gap-2">' +
                        '<div class="cs-skeleton cs-skeleton-badge" style="width: 80px;"></div>' +
                        '<div class="cs-skeleton cs-skeleton-badge" style="width: 80px;"></div>' +
                    '</div>' +
                '</div>' +
                '<div class="cs-skeleton-table-wrapper">' +
                    '<div class="cs-skeleton-table-row pb-3 border-b border-slate-200">' +
                        '<div class="cs-skeleton cs-skeleton-text" style="width: 25%;"></div>' +
                        '<div class="cs-skeleton cs-skeleton-text" style="width: 25%;"></div>' +
                        '<div class="cs-skeleton cs-skeleton-text" style="width: 20%;"></div>' +
                        '<div class="cs-skeleton cs-skeleton-text" style="width: 15%;"></div>' +
                        '<div class="cs-skeleton cs-skeleton-text" style="width: 15%;"></div>' +
                    '</div>' +
                    [1, 2, 3, 4, 5, 6].map(function () {
                        return '<div class="cs-skeleton-table-row">' +
                            '<div class="cs-skeleton cs-skeleton-text" style="width: 25%;"></div>' +
                            '<div class="cs-skeleton cs-skeleton-text" style="width: 25%;"></div>' +
                            '<div class="cs-skeleton cs-skeleton-badge" style="width: 20%;"></div>' +
                            '<div class="cs-skeleton cs-skeleton-text-sm" style="width: 15%;"></div>' +
                            '<div class="cs-skeleton cs-skeleton-btn" style="width: 15%; height: 2rem;"></div>' +
                        '</div>';
                    }).join('') +
                '</div>' +
            '</div>';
        }

        // Umpan balik instan saat memuat: hanya tautan dengan path paling spesifik yang cocok (bukan semua
        // awalan, mis. /rooms untuk /rooms/manage). Status akhir disalin dari sidebar hasil render server.
        function updateActiveSidebar(targetUrl) {
            var currentPath = new URL(targetUrl, window.location.origin).pathname;
            var best = '';
            var links = Array.prototype.slice.call(document.querySelectorAll('.cs-sidebar-link'));
            links.forEach(function (link) {
                var linkPath = new URL(link.href, window.location.origin).pathname;
                var matches = linkPath === currentPath || (linkPath !== '/' && currentPath.indexOf(linkPath + '/') === 0);
                if (matches && linkPath.length > best.length) {
                    best = linkPath;
                }
            });
            links.forEach(function (link) {
                if (best && new URL(link.href, window.location.origin).pathname === best) {
                    link.setAttribute('aria-current', 'page');
                } else {
                    link.removeAttribute('aria-current');
                }
            });
        }

        // Menu aktif mengikuti render server (x-sidebar-link memakai pola routeIs), urutan tautan sama.
        function syncActiveSidebar(doc) {
            var serverLinks = doc.querySelectorAll('.cs-sidebar-link');
            document.querySelectorAll('.cs-sidebar-link').forEach(function (link, i) {
                var current = serverLinks[i] ? serverLinks[i].getAttribute('aria-current') : null;
                if (current) {
                    link.setAttribute('aria-current', current);
                } else {
                    link.removeAttribute('aria-current');
                }
            });
        }

        // Halaman baru menandai ringkasannya dengan [data-spa-announce]; teks itu dibacakan lewat live region
        // global (live region di dalam konten yang baru diganti tidak dibacakan pembaca layar).
        function announcePage(root) {
            var source = root.querySelector('[data-spa-announce]');
            if (!source) {
                return;
            }
            var live = document.getElementById('cs-spa-live');
            if (!live) {
                live = document.createElement('div');
                live.id = 'cs-spa-live';
                live.className = 'sr-only';
                live.setAttribute('aria-live', 'polite');
                document.body.appendChild(live);
            }
            live.textContent = '';
            window.setTimeout(function () { live.textContent = source.textContent.replace(/\s+/g, ' ').trim(); }, 50);
        }

        var currentAbortController = null;

        function navigateTo(url, pushState) {
            var mainContent = document.getElementById('main-content');
            if (!mainContent) {
                window.location.href = url;
                return;
            }

            if (currentAbortController) {
                currentAbortController.abort();
            }
            currentAbortController = new AbortController();

            // Beri tahu komponen global sebelum konten diganti: drawer ponsel menutup,
            // pemindai QR mematikan kamera (lihat qr.js).
            document.dispatchEvent(new CustomEvent('cs:before-navigate', { detail: { url: url } }));

            // Beri feedback visual langsung pada sidebar
            updateActiveSidebar(url);

            // Pasang tampilan kerangka Skeleton secara instan
            var skeletonHtml = getSkeletonHtml(url);
            var applySkeleton = function () {
                mainContent.innerHTML = skeletonHtml;
            };

            if (document.startViewTransition && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                document.startViewTransition(applySkeleton);
            } else {
                applySkeleton();
            }

            if (pushState !== false) {
                // Hash dipasang setelah konten dimuat (focusTarget) agar CSS :target ikut aktif.
                var pageUrl = url.split('#')[0];
                window.history.pushState({ url: pageUrl }, '', pageUrl);
                var parsed = new URL(pageUrl, window.location.origin);
                lastPage = parsed.pathname + parsed.search;
            }

            window.scrollTo({ top: 0, behavior: 'instant' });

            // Ambil live data halaman baru di background
            fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Campus-Space-SPA': '1'
                },
                signal: currentAbortController.signal
            })
            .then(function (res) {
                if (!res.ok) {
                    window.location.href = url;
                    return null;
                }
                // fetch mengikuti redirect (mis. /bookings -> /bookings/mine): pakai URL akhir untuk riwayat & menu.
                if (res.redirected && res.url) {
                    var hash = new URL(url, window.location.origin).hash;
                    var finalUrl = res.url.split('#')[0];
                    var finalParsed = new URL(finalUrl, window.location.origin);
                    window.history.replaceState({ url: finalUrl }, '', finalUrl);
                    lastPage = finalParsed.pathname + finalParsed.search;
                    updateActiveSidebar(finalUrl);
                    url = finalUrl + hash;
                }
                return res.text();
            })
            .then(function (html) {
                if (!html) {
                    return;
                }
                var parser = new DOMParser();
                var doc = parser.parseFromString(html, 'text/html');

                var newTitle = doc.querySelector('title');
                if (newTitle) {
                    document.title = newTitle.innerText;
                }

                // Halaman di luar layout aplikasi (mis. login karena sesi habis): muat penuh URL akhirnya.
                var newMain = doc.getElementById('main-content');
                if (!newMain || !doc.getElementById('cs-sidebar')) {
                    window.location.href = url;
                    return;
                }
                syncActiveSidebar(doc);

                // Inisialisasi elemen halaman baru tepat setelah konten diganti (di dalam callback View Transition,
                // yang berjalan asinkron), lalu beri tahu modul lain (app.js memuat qr.js bila perlu).
                var applyContent = function () {
                    mainContent.innerHTML = newMain.innerHTML;
                    initPage(mainContent);
                    document.dispatchEvent(new CustomEvent('cs:page-load', { detail: { root: mainContent } }));
                    announcePage(mainContent);
                };

                // Tautan ber-hash (mis. sel kalender -> #detail-heading): fokus ke target, bukan awal konten.
                var focusTarget = function () {
                    var hash = new URL(url, window.location.origin).hash;
                    var target = hash ? document.getElementById(decodeURIComponent(hash.slice(1))) : null;
                    if (target && window.location.hash !== hash) {
                        window.location.hash = hash;
                    }
                    if (target && target.hasAttribute('tabindex')) {
                        target.focus();
                        target.scrollIntoView({ block: 'start' });
                    } else {
                        // Fokus untuk pembaca layar tanpa menggulir: di ponsel focus() biasa menggeser halaman
                        // sehingga breadcrumb tertutup topbar.
                        mainContent.focus({ preventScroll: true });
                    }
                };

                if (document.startViewTransition && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    var transition = document.startViewTransition(applyContent);
                    transition.finished.finally(focusTarget);
                } else {
                    applyContent();
                    focusTarget();
                }
            })
            .catch(function (err) {
                if (err.name === 'AbortError') {
                    return;
                }
                window.location.href = url;
            });
        }

        // Tangkap klik tautan navigasi internal
        document.addEventListener('click', function (e) {
            var anchor = e.target.closest('a');
            if (!anchor) {
                return;
            }

            // Lewati klik dengan modifikasi keyboard
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) {
                return;
            }

            if (anchor.target && anchor.target !== '_self') {
                return;
            }

            if (anchor.hasAttribute('download') || anchor.href.indexOf('mailto:') === 0 || anchor.href.indexOf('tel:') === 0) {
                return;
            }

            var currentUrl = new URL(window.location.href);
            var targetUrl;
            try {
                targetUrl = new URL(anchor.href, window.location.origin);
            } catch (err) {
                return;
            }

            if (targetUrl.origin !== currentUrl.origin) {
                return;
            }

            if (targetUrl.pathname === currentUrl.pathname && targetUrl.search === currentUrl.search && targetUrl.hash) {
                return;
            }

            if (targetUrl.pathname.indexOf('/logout') !== -1) {
                return;
            }

            e.preventDefault();
            navigateTo(anchor.href, true);
        });

        // Form GET [data-spa-submit] (filter kalender & Jelajahi Ruangan): muat hasil lewat navigasi SPA
        // berskeleton, URL ikut berubah sehingga bisa dibagikan dan tombol Back berfungsi.
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (e.defaultPrevented || !form.matches('form[data-spa-submit]')
                || (form.getAttribute('method') || 'get').toLowerCase() !== 'get') {
                return;
            }
            e.preventDefault();
            var params = new URLSearchParams(new FormData(form)).toString(); // memicu event formdata
            navigateTo(form.action.split('?')[0] + (params ? '?' + params : ''), true);
        });

        window.addEventListener('popstate', function () {
            var page = window.location.pathname + window.location.search;
            // Back/Forward yang hanya berganti hash (#hari-...): biarkan browser, tidak perlu memuat ulang.
            if (page === lastPage) {
                return;
            }
            lastPage = page;
            navigateTo(window.location.href, false);
        });
    }

    // Sekali per pemuatan dokumen: listener di document/window dan elemen layout di luar #main-content.
    function initGlobal() {
        initNetworkAwareSkeleton();
        initSpaNavigation();
        initSubmitLoading();
        initConfirm();
        initAutoRefresh();
        initDrawer();
    }

    // Per halaman: elemen di dalam root (#main-content setelah navigasi SPA, atau document saat dimuat).
    // Setiap fungsi aman dipanggil berulang (penanda data-*-ready / data-enhanced per elemen).
    // Form booking/jadwal [data-booking-slots] (R2): setelah ruang & tanggal dipilih, ambil rooms.slots lalu
    // nonaktifkan jam mulai yang terisi (jadwal/booking disetujui) atau sudah lewat; jam selesai tidak boleh melewati
    // slot terisi berikutnya. "Diajukan" (pending orang lain) tetap bisa dipilih dengan label peringatan.
    function initBookingSlots(root) {
        root.querySelectorAll('[data-booking-slots]').forEach(function (box) {
            var room = document.getElementById(box.dataset.room);
            var date = document.getElementById(box.dataset.date);
            var start = document.getElementById(box.dataset.start);
            var end = document.getElementById(box.dataset.end);
            var live = box.querySelector('[data-slots-live]');
            if (box.dataset.slotsReady === 'true' || !room || !date || !start || !end || !window.fetch) {
                return;
            }
            box.dataset.slotsReady = 'true';

            var slots = null;
            var closed = false;
            var controller = null;

            function setLabel(option, suffix) {
                option.textContent = (option.dataset.label || option.value) + (suffix ? ' (' + suffix + ')' : '');
            }

            function apply() {
                var byStart = {};
                (slots || []).forEach(function (s) { byStart[s.start] = s; });

                Array.prototype.forEach.call(start.options, function (option) {
                    if (!option.value) {
                        return;
                    }
                    var s = byStart[option.value];
                    var suffix = closed ? 'libur' : s && s.blocked ? 'terisi' : s && s.past ? 'sudah lewat'
                        : s && s.state === 'pending' ? 'diajukan' : '';
                    // Pilihan yang sedang terpilih tidak dinonaktifkan/dikosongkan (mis. slot hasil penyesuaian booking
                    // lama): cukup diberi label, validasi bentrok di server yang menampilkan pesannya.
                    option.disabled = !option.selected && (closed || !!(s && (s.blocked || s.past)));
                    setLabel(option, suffix);
                });

                Array.prototype.forEach.call(end.options, function (option) {
                    if (!option.value) {
                        return;
                    }
                    var disabled = closed;
                    var suffix = closed ? 'libur' : '';
                    if (!closed && start.value) {
                        // Tidak boleh sebelum/sama dengan jam mulai, atau melewati slot terisi berikutnya.
                        disabled = option.value <= start.value || (slots || []).some(function (s) {
                            return s.blocked && s.start >= start.value && s.start < option.value;
                        });
                        suffix = option.value > start.value && disabled ? 'terisi' : '';
                    } else if (!closed && slots) {
                        var before = slots.filter(function (s) { return s.end === option.value; })[0];
                        disabled = !!(before && before.blocked);
                        suffix = disabled ? 'terisi' : '';
                    }
                    option.disabled = disabled && !option.selected;
                    setLabel(option, suffix);
                });
            }

            function announce(text) {
                if (live) {
                    live.textContent = text;
                }
            }

            function load() {
                if (controller) {
                    controller.abort();
                }
                slots = null;
                closed = false;
                if (!room.value || !/^\d{4}-\d{2}-\d{2}$/.test(date.value)) {
                    apply();
                    return;
                }
                controller = new AbortController();
                var url = box.dataset.endpoint.replace('__ROOM__', encodeURIComponent(room.value))
                    + '?date=' + encodeURIComponent(date.value)
                    + (box.dataset.except ? '&except=' + encodeURIComponent(box.dataset.except) : '');
                fetchJson(url, controller.signal).then(function (body) {
                    closed = !!body.closed;
                    slots = body.slots || [];
                    apply();
                    var taken = slots.filter(function (s) { return s.blocked; }).length;
                    var clash = [start, end].some(function (select) {
                        var chosen = select.options[select.selectedIndex];
                        return chosen && chosen.value && / \((terisi|sudah lewat|libur)\)$/.test(chosen.textContent);
                    });
                    announce((closed ? (body.message || '') : taken
                        ? taken + ' slot terisi pada tanggal ini dan tidak dapat dipilih.'
                        : 'Semua slot pada tanggal ini masih tersedia.')
                        + (clash ? ' Jam yang terpilih tidak tersedia; pilih jam lain.' : ''));
                }).catch(function (error) {
                    if (error.name === 'AbortError') {
                        return;
                    }
                    slots = null;
                    apply();
                    announce(error.status === 422 ? error.message : '');
                });
            }

            room.addEventListener('change', load);
            date.addEventListener('change', load);
            start.addEventListener('change', apply);
            load();
        });
    }

    function initPage(root) {
        initBookingSlots(root);
        initPhotoPreview(root);
        initPrint(root);
        initDismiss(root);
        initDialogs(root);
        initSearchComboboxes(root);
        initAutoSubmit(root);
        initFormQuery(root);
        initLiveResults(root);
        root.querySelectorAll('form[data-cs-validate]').forEach(enhanceForm);

        // <details data-focus-on-open>: fokus ke isian pertama saat panel dibuka (form Reject).
        root.querySelectorAll('details[data-focus-on-open]').forEach(function (details) {
            if (details.dataset.focusReady === 'true') {
                return;
            }
            details.dataset.focusReady = 'true';
            details.addEventListener('toggle', function () {
                if (details.open) {
                    // Lewati input hidden (_token dari @csrf) yang tidak bisa difokus.
                    var field = details.querySelector('textarea, select, input:not([type="hidden"])');
                    if (field) {
                        field.focus();
                    }
                }
            });
        });
    }

    function init() {
        initGlobal();
        initPage(document);

        // Fokus ke field pertama yang ditandai galat oleh server setelah redirect.
        var firstInvalid = document.querySelector('form [aria-invalid="true"]');
        if (firstInvalid) {
            firstInvalid.focus();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

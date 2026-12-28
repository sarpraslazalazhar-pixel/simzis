(() => {
    'use strict';

    const rupiah = value => 'Rp ' + BigInt(value).toLocaleString('id-ID');
    const percent = bps => (bps / 100).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%';
    const parseDigits = raw => String(raw || '').replace(/[^\d]/g, '');
    const formatThousands = raw => {
        const digits = parseDigits(raw).replace(/^0+(?=\d)/, '');
        return digits === '' ? '' : digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    };
    const applyThousandsInput = input => {
        const raw = input.value;
        const rawDigits = parseDigits(raw);
        const stripped = rawDigits.replace(/^0+(?=\d)/, '');
        const formatted = stripped === '' ? '' : stripped.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        if (formatted === raw) return;
        const caret = input.selectionStart;
        const leadingTrimmed = rawDigits.length - stripped.length;
        const digitsBefore = caret === null ? null : Math.max(0, parseDigits(raw.slice(0, caret)).length - leadingTrimmed);
        input.value = formatted;
        if (digitsBefore !== null && typeof input.setSelectionRange === 'function') {
            let pos = 0;
            let seen = 0;
            while (pos < formatted.length && seen < digitsBefore) {
                if (/\d/.test(formatted[pos])) seen++;
                pos++;
            }
            input.setSelectionRange(pos, pos);
        }
    };

    const parseBps = raw => {
        const clean = String(raw || '').replace(/%/g, '').replace(/\s+/g, '').replace(',', '.');
        if (clean === '' || !/^\d{1,3}(?:\.\d{1,2})?$/.test(clean)) return null;
        const parts = clean.split('.');
        const bps = (parseInt(parts[0], 10) * 100) + parseInt((parts[1] || '').padEnd(2, '0'), 10);
        return bps >= 0 && bps <= 10000 ? bps : null;
    };

    // Legacy Program / Perjanjian rate helper
    document.addEventListener('input', event => {
        if (!event.target.matches('[data-rate]')) return;
        const input = event.target;
        const value = Number(input.value.replace(',', '.'));
        const valid = !input.validity.patternMismatch && value >= 0 && value <= 100;
        input.setCustomValidity(valid ? '' : 'Gunakan 0 sampai 100 dengan maksimal dua angka desimal.');
        if (input.nextElementSibling) {
            input.nextElementSibling.textContent = valid && input.value !== '' ? percent(10000 - Math.round(value * 100)) : '—';
        }
    });

    document.addEventListener('change', event => {
        if (!event.target.closest('#agreement-filter')) return;
        const msg = document.getElementById('agreement-message');
        const frm = document.getElementById('agreement-form');
        const hist = document.getElementById('agreement-history');
        if (msg) msg.hidden = false;
        if (frm) frm.hidden = true;
        if (hist) hist.hidden = true;
    });

    const mounted = new WeakSet();

    function mountDepositForm() {
        const form = document.querySelector('#deposit-form[data-deposit-form-v2="1"]');
        if (!form || mounted.has(form)) return;
        mounted.add(form);

        let config = {};
        try {
            config = JSON.parse(form.getAttribute('data-config') || '{}') || {};
        } catch (e) {
            config = {};
        }

        const serviceSel = form.querySelector('#dep_service');
        const channelWrap = form.querySelector('#dep-channel-wrap');
        const rowsWrap = form.querySelector('#dep-rows-container');
        const addBtn = form.querySelector('#dep-add-row-btn');
        const grandTotalEl = form.querySelector('#dep-grand-total');
        const submitBtn = form.querySelector('#dep-submit-btn');
        const subtitleEl = form.querySelector('#dep-rows-subtitle');
        const inputCls = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-400 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
        const selectCls = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';

        const getService = () => (serviceSel ? serviceSel.value : 'ZISWAF');
        const getChannel = () => {
            if (getService() !== 'QURBAN') return 'REGULAR';
            const checked = form.querySelector('input[name="channel"]:checked');
            return checked ? checked.value : 'LAZ';
        };

        let rowSeq = 0;

        const renumberRows = () => {
            const cards = Array.from(rowsWrap.querySelectorAll('[data-dep-row]'));
            cards.forEach((card, idx) => {
                const title = card.querySelector('[data-row-title]');
                if (title) title.textContent = 'Baris #' + (idx + 1);
                const rm = card.querySelector('[data-row-remove]');
                if (rm) rm.classList.toggle('hidden', cards.length <= 1);
            });
        };

        const recalc = () => {
            const ch = getChannel();
            let sum = 0n;
            let invalid = false;

            rowsWrap.querySelectorAll('[data-dep-row]').forEach(card => {
                let rowTotal = 0n;
                if (ch === 'LAZ') {
                    const catSel = card.querySelector('[data-row-catalog]');
                    const qtyInp = card.querySelector('[data-row-qty]');
                    const opt = catSel && catSel.selectedOptions ? catSel.selectedOptions[0] : null;
                    const price = opt ? BigInt(parseDigits(opt.getAttribute('data-price') || '0') || '0') : 0n;
                    const qty = BigInt(parseDigits(qtyInp ? qtyInp.value : '0') || '0');
                    rowTotal = price * qty;
                    const sub = card.querySelector('[data-row-subtotal]');
                    if (sub) sub.textContent = 'Subtotal: ' + rupiah(rowTotal);
                } else if (ch === 'MPZ') {
                    const priceInp = card.querySelector('[data-row-price]');
                    const qtyInp = card.querySelector('[data-row-qty]');
                    const price = BigInt(parseDigits(priceInp ? priceInp.value : '0') || '0');
                    const qty = BigInt(parseDigits(qtyInp ? qtyInp.value : '0') || '0');
                    if ((price > 0n) !== (qty > 0n)) invalid = true;
                    rowTotal = price * qty;
                    const sub = card.querySelector('[data-row-subtotal]');
                    if (sub) sub.textContent = 'Subtotal: ' + rupiah(rowTotal);
                } else {
                    const amtInp = card.querySelector('[data-row-amount]');
                    rowTotal = BigInt(parseDigits(amtInp ? amtInp.value : '0') || '0');
                }
                sum += rowTotal;
            });

            if (grandTotalEl) grandTotalEl.textContent = rupiah(sum);
            const tooBig = sum > 99999999999999n;
            if (submitBtn) submitBtn.disabled = invalid || tooBig || sum <= 0n;
            form.setAttribute('data-confirm', 'Simpan setoran sebesar ' + rupiah(sum) + ' ke antrean Verifikasi Setoran?');
        };

        const createField = (labelText, controlEl, wrapClass) => {
            const wrap = document.createElement('div');
            if (wrapClass) wrap.className = wrapClass;
            const lbl = document.createElement('label');
            lbl.className = 'mb-1 block text-xs font-semibold text-midnight';
            lbl.textContent = labelText;
            wrap.append(lbl, controlEl);
            return wrap;
        };

        const addRow = (seed) => {
            const data = seed || {};
            const idx = rowSeq++;
            const svc = getService();
            const ch = getChannel();

            const card = document.createElement('div');
            card.setAttribute('data-dep-row', String(idx));
            card.className = 'rounded-xl border border-cool-gray bg-cloud-white p-3.5 sm:p-4 space-y-3';

            const head = document.createElement('div');
            head.className = 'flex items-center justify-between gap-2';
            const title = document.createElement('span');
            title.setAttribute('data-row-title', '1');
            title.className = 'text-xs font-bold text-midnight';
            title.textContent = 'Baris #1';

            const rmBtn = document.createElement('button');
            rmBtn.type = 'button';
            rmBtn.setAttribute('data-row-remove', '1');
            rmBtn.className = 'inline-flex min-h-8 cursor-pointer items-center gap-1 rounded-lg border-0 bg-transparent px-2 text-xs font-semibold text-err-ink hover:bg-err-bg';
            const rmIcon = document.createElement('span');
            rmIcon.className = 'ms-icon ms-icon-sm';
            rmIcon.setAttribute('aria-hidden', 'true');
            rmIcon.textContent = 'delete';
            const rmText = document.createElement('span');
            rmText.textContent = 'Hapus';
            rmBtn.append(rmIcon, rmText);
            rmBtn.addEventListener('click', () => {
                card.remove();
                renumberRows();
                recalc();
            });
            head.append(title, rmBtn);

            const grid = document.createElement('div');
            const descInp = document.createElement('input');
            descInp.type = 'text';
            descInp.name = 'items[' + idx + '][description]';
            descInp.maxLength = 255;
            descInp.className = inputCls;
            descInp.value = data.description || '';
            descInp.placeholder = ch === 'REGULAR'
                ? 'Contoh: Donatur infaq Jumat, kelas 5A, dll.'
                : 'Contoh: Atas nama keluarga / kelas, dll.';

            if (ch === 'LAZ') {
                grid.className = 'grid grid-cols-1 gap-3 md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,0.55fr)]';
                const catSel = document.createElement('select');
                catSel.name = 'items[' + idx + '][catalog_id]';
                catSel.className = selectCls;
                catSel.setAttribute('data-row-catalog', '1');
                catSel.required = true;
                catSel.add(new Option('Pilih Katalog Qurban', ''));
                (config.catalog || []).forEach(c => {
                    const animalLabel = c.animal === 'SAPI' ? 'Sapi' : 'Kambing/Domba';
                    const opt = new Option(animalLabel + ' · ' + c.zone + ' · ' + c.variant + ' (' + rupiah(c.price_rp) + '/' + c.unit_label + ')', String(c.id));
                    opt.setAttribute('data-price', String(c.price_rp));
                    if (String(data.catalog_id || '') === String(c.id)) opt.selected = true;
                    catSel.add(opt);
                });

                const qtyInp = document.createElement('input');
                qtyInp.type = 'number';
                qtyInp.name = 'items[' + idx + '][qty]';
                qtyInp.min = '1';
                qtyInp.max = '99999';
                qtyInp.className = inputCls + ' text-right font-mono tabular-nums';
                qtyInp.setAttribute('data-row-qty', '1');
                qtyInp.value = data.qty || '1';
                qtyInp.required = true;

                const sub = document.createElement('p');
                sub.setAttribute('data-row-subtotal', '1');
                sub.className = 'text-right font-mono text-xs font-bold tabular-nums text-royal-blue';
                sub.textContent = 'Subtotal: Rp 0';

                grid.append(
                    createField('Pilihan Katalog Qurban *', catSel),
                    createField('Campaign (Opsional)', descInp),
                    createField('Jumlah *', qtyInp)
                );
                card.append(head, grid, sub);
            } else if (ch === 'MPZ') {
                grid.className = 'grid grid-cols-1 gap-3 md:grid-cols-[minmax(0,0.85fr)_minmax(0,1fr)_minmax(0,0.85fr)_minmax(0,0.5fr)]';
                const animalSel = document.createElement('select');
                animalSel.name = 'items[' + idx + '][code]';
                animalSel.className = selectCls;
                animalSel.required = true;
                animalSel.add(new Option('Pilih Hewan', ''));
                const animals = (config.serviceItems && config.serviceItems.QURBAN) || {};
                Object.entries(animals).forEach(([k, label]) => {
                    const opt = new Option(label, k);
                    if (String(data.code || '') === k) opt.selected = true;
                    animalSel.add(opt);
                });

                const priceInp = document.createElement('input');
                priceInp.type = 'text';
                priceInp.inputMode = 'numeric';
                priceInp.name = 'items[' + idx + '][price]';
                priceInp.className = inputCls + ' text-right font-mono tabular-nums';
                priceInp.setAttribute('data-row-price', '1');
                priceInp.placeholder = '0';
                priceInp.value = formatThousands(data.price || '');
                priceInp.required = true;

                const qtyInp = document.createElement('input');
                qtyInp.type = 'number';
                qtyInp.name = 'items[' + idx + '][qty]';
                qtyInp.min = '1';
                qtyInp.max = '99999';
                qtyInp.className = inputCls + ' text-right font-mono tabular-nums';
                qtyInp.setAttribute('data-row-qty', '1');
                qtyInp.placeholder = '1';
                qtyInp.value = data.qty || '';
                qtyInp.required = true;

                const sub = document.createElement('p');
                sub.setAttribute('data-row-subtotal', '1');
                sub.className = 'text-right font-mono text-xs font-bold tabular-nums text-royal-blue';
                sub.textContent = 'Subtotal: Rp 0';

                grid.append(
                    createField('Hewan Qurban *', animalSel),
                    createField('Campaign (Opsional)', descInp),
                    createField('Harga per Ekor (Rp) *', priceInp),
                    createField('Jumlah *', qtyInp)
                );
                card.append(head, grid, sub);
            } else {
                // ZISWAF (7 akad) / RAMADAN (9 akad) — exact 3-column layout matching screenshot!
                grid.className = 'grid grid-cols-1 gap-3 md:grid-cols-[minmax(0,1.25fr)_minmax(0,1.05fr)_minmax(0,0.85fr)]';
                const akadSel = document.createElement('select');
                akadSel.name = 'items[' + idx + '][code]';
                akadSel.className = selectCls;
                akadSel.required = true;
                akadSel.add(new Option('Pilih Jenis Akad', ''));
                const akadItems = (config.serviceItems && config.serviceItems[svc]) || {};
                Object.entries(akadItems).forEach(([k, label]) => {
                    const opt = new Option(label, k);
                    if (String(data.code || '') === k) opt.selected = true;
                    akadSel.add(opt);
                });

                const amtInp = document.createElement('input');
                amtInp.type = 'text';
                amtInp.inputMode = 'numeric';
                amtInp.name = 'items[' + idx + '][amount]';
                amtInp.className = inputCls + ' text-right font-mono tabular-nums';
                amtInp.setAttribute('data-row-amount', '1');
                amtInp.placeholder = '0';
                amtInp.value = formatThousands(data.amount || '');
                amtInp.required = true;

                grid.append(
                    createField('Campaign (Opsional)', descInp),
                    createField('Jenis Akad *', akadSel),
                    createField('Nominal Setoran (Rp) *', amtInp)
                );
                card.append(head, grid);
            }

            rowsWrap.append(card);
            renumberRows();
            recalc();
        };

        const rebuildRows = (seeds) => {
            const isQurban = getService() === 'QURBAN';
            if (channelWrap) {
                channelWrap.classList.toggle('hidden', !isQurban);
                channelWrap.querySelectorAll('input[name="channel"]').forEach(r => {
                    r.disabled = !isQurban;
                });
            }
            if (subtitleEl) {
                subtitleEl.textContent = isQurban
                    ? (getChannel() === 'LAZ'
                        ? 'Pilih paket hewan dari katalog resmi Qurban LAZ (100% dikelola LAZ).'
                        : 'Catat jenis hewan, harga per ekor, dan jumlah ekor (tanpa % LAZ saat input).')
                    : 'Tambahkan item setoran dengan uraian keterangan, jenis akad, dan nominal penuh ke LAZ (tanpa % LAZ).';
            }
            rowsWrap.replaceChildren();
            rowSeq = 0;
            const list = Array.isArray(seeds) && seeds.length > 0 ? seeds : [{}];
            list.forEach(s => addRow(s));
        };

        if (addBtn) {
            addBtn.addEventListener('click', () => addRow({}));
        }
        if (serviceSel) {
            serviceSel.addEventListener('change', () => rebuildRows([]));
        }
        form.querySelectorAll('input[name="channel"]').forEach(r => {
            r.addEventListener('change', () => rebuildRows([]));
        });
        rowsWrap.addEventListener('input', event => {
            if (event.target.matches('[data-row-amount], [data-row-price]')) {
                applyThousandsInput(event.target);
            }
            recalc();
        });
        rowsWrap.addEventListener('change', recalc);
        form.addEventListener('submit', () => {
            if (submitBtn) submitBtn.disabled = true;
        });

        rebuildRows(config.initialRows);
    }

    function mountBulkVerify() {
        const bulkForm = document.getElementById('bulk-verify-form');
        if (!bulkForm || mounted.has(bulkForm)) return;
        mounted.add(bulkForm);

        const host = bulkForm.querySelector('[data-verify-hidden-ids]');
        const countEl = document.getElementById('verify-bulk-count');
        const allCb = document.querySelector('[data-verify-check-all]');

        const sync = () => {
            const ids = Array.from(document.querySelectorAll('[data-verify-check]:checked')).map(cb => cb.value);
            if (countEl) countEl.textContent = String(ids.length);
            bulkForm.classList.toggle('hidden', ids.length === 0);
            if (host) {
                host.replaceChildren();
                ids.forEach(id => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden';
                    inp.name = 'deposit_ids[]';
                    inp.value = id;
                    host.append(inp);
                });
            }
        };

        document.querySelectorAll('[data-verify-check]').forEach(cb => cb.addEventListener('change', sync));
        if (allCb) {
            allCb.addEventListener('change', () => {
                document.querySelectorAll('[data-verify-check]').forEach(cb => {
                    cb.checked = allCb.checked;
                });
                sync();
            });
        }
        sync();
    }

    function mountRefundBatch() {
        const form = document.getElementById('refund-batch-form');
        if (!form || mounted.has(form)) return;
        mounted.add(form);

        const countEl = document.getElementById('rb-count');
        const amtEl = document.getElementById('rb-amount');
        const lazEl = document.getElementById('rb-laz');
        const retEl = document.getElementById('rb-return');
        const transferWrap = document.getElementById('rb-transfer-fields');
        const zeroNote = document.getElementById('rb-zero-note');
        const submitBtn = document.getElementById('rb-submit-btn');
        const resetBtn = document.getElementById('refund-reset-defaults');

        const recalc = () => {
            const checkedIds = new Set(Array.from(form.querySelectorAll('[data-refund-dep-check]:checked')).map(cb => cb.value));
            let totalAmt = 0n;
            let totalLaz = 0n;
            let totalRet = 0n;
            let hasInvalid = false;

            form.querySelectorAll('[data-refund-line]').forEach(tr => {
                const depId = tr.getAttribute('data-dep-id');
                const amt = BigInt(tr.getAttribute('data-amount') || '0');
                const defBps = parseInt(tr.getAttribute('data-default-bps') || '0', 10);
                const inp = tr.querySelector('[data-refund-laz-pct]');
                const mpzPctEl = tr.querySelector('[data-refund-mpz-pct]');
                const lazRpEl = tr.querySelector('[data-refund-laz-rp]');
                const retRpEl = tr.querySelector('[data-refund-ret-rp]');
                const badge = tr.querySelector('[data-custom-badge]');

                const bps = inp ? parseBps(inp.value) : defBps;
                if (inp) {
                    if (bps === null) {
                        inp.classList.add('border-err-ink');
                        if (checkedIds.has(depId)) hasInvalid = true;
                    } else {
                        inp.classList.remove('border-err-ink');
                    }
                }
                const effectiveBps = bps === null ? defBps : bps;
                const lazRp = (amt * BigInt(effectiveBps) + 5000n) / 10000n;
                const retRp = amt - lazRp;

                if (mpzPctEl) mpzPctEl.textContent = percent(10000 - effectiveBps);
                if (lazRpEl) lazRpEl.textContent = rupiah(lazRp);
                if (retRpEl) retRpEl.textContent = rupiah(retRp);
                if (badge) badge.classList.toggle('hidden', effectiveBps === defBps);

                if (checkedIds.has(depId)) {
                    totalAmt += amt;
                    totalLaz += lazRp;
                    totalRet += retRp;
                }
            });

            if (countEl) countEl.textContent = String(checkedIds.size);
            if (amtEl) amtEl.textContent = rupiah(totalAmt);
            if (lazEl) lazEl.textContent = rupiah(totalLaz);
            if (retEl) retEl.textContent = rupiah(totalRet);

            const needsTransfer = totalRet > 0n;
            if (transferWrap) {
                transferWrap.classList.toggle('hidden', !needsTransfer);
                transferWrap.querySelectorAll('select, input').forEach(el => {
                    el.disabled = !needsTransfer;
                    if (el.id === 'rb_account' || el.id === 'rb_date' || el.id === 'rb_proof') {
                        el.required = needsTransfer;
                    }
                });
            }
            if (zeroNote) {
                zeroNote.classList.toggle('hidden', checkedIds.size === 0 || needsTransfer);
            }
            const missingVerifiedAcc = needsTransfer && !form.querySelector('#rb_account');
            if (submitBtn) {
                submitBtn.disabled = checkedIds.size === 0 || hasInvalid || missingVerifiedAcc;
            }
        };

        form.addEventListener('input', recalc);
        form.addEventListener('change', recalc);
        if (resetBtn) {
            resetBtn.addEventListener('click', () => {
                form.querySelectorAll('[data-refund-line]').forEach(tr => {
                    const defBps = parseInt(tr.getAttribute('data-default-bps') || '0', 10);
                    const inp = tr.querySelector('[data-refund-laz-pct]');
                    if (inp) {
                        const pct = (defBps / 100).toString().replace('.', ',');
                        inp.value = pct;
                    }
                });
                recalc();
            });
        }
        recalc();
    }

    function mountAll() {
        mountDepositForm();
        mountBulkVerify();
        mountRefundBatch();
    }

    document.addEventListener('htmx:afterSettle', mountAll);
    document.addEventListener('htmx:historyRestore', mountAll);
    mountAll();
})();

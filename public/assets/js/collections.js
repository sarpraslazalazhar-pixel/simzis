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

        const dateInp = form.querySelector('#dep_date');
        const hijriInfoEl = form.querySelector('#dep-hijri-info');
        const hijriTextEl = form.querySelector('[data-hijri-text]');
        const overrideCb = form.querySelector('#dep_manual_override');
        const serviceHintEl = form.querySelector('#dep-service-hint');
        const serviceSel = form.querySelector('#dep_service');
        const channelWrap = form.querySelector('#dep-channel-wrap');
        const rowsWrap = form.querySelector('#dep-rows-container');
        const addBtn = form.querySelector('#dep-add-row-btn');
        const grandTotalEl = form.querySelector('#dep-grand-total');
        const submitBtn = form.querySelector('#dep-submit-btn');
        const subtitleEl = form.querySelector('#dep-rows-subtitle');
        const inputCls = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-400 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';
        const selectCls = 'h-11 w-full rounded-[10px] border border-slate-300 bg-white pl-3 pr-8 text-sm text-midnight hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';

        let mabimsCache = null;
        const isoToDayNum = iso => {
            const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso || ''));
            if (!m) return null;
            const y = Number(m[1]), mo = Number(m[2]), d = Number(m[3]);
            const ms = Date.UTC(y, mo - 1, d);
            const check = new Date(ms);
            if (check.getUTCFullYear() !== y || check.getUTCMonth() !== mo - 1 || check.getUTCDate() !== d) return null;
            return Math.floor(ms / 86400000);
        };
        const getMabimsState = hijriCfg => {
            if (mabimsCache) return mabimsCache;
            const baseDay = Number(hijriCfg.baseDay);
            const minYear = Number(hijriCfg.minYear || 1300);
            const monthCount = Number(hijriCfg.monthCount || 3972);
            const hex = String(hijriCfg.bitmask || '');
            if (!hex || !Number.isFinite(baseDay) || monthCount <= 0) return null;

            const base = new Int32Array(monthCount);
            base[0] = baseDay;
            for (let i = 0; i < monthCount - 1; i++) {
                const nibble = parseInt(hex[i >> 2] || '0', 16);
                const bit = (nibble >> (3 - (i & 3))) & 1;
                base[i + 1] = base[i] + 29 + bit;
            }
            const starts = Int32Array.from(base);
            const flags = new Uint8Array(monthCount);
            const overrides = hijriCfg.overrides || {};
            Object.entries(overrides).forEach(([key, iso]) => {
                const km = /^(\d{3,4})-(\d{1,2})$/.exec(key);
                const dn = isoToDayNum(iso);
                if (!km || dn === null) return;
                const hy = Number(km[1]), hm = Number(km[2]);
                if (hm < 1 || hm > 12) return;
                const idx = (hy - minYear) * 12 + (hm - 1);
                if (idx < 0 || idx >= monthCount || Math.abs(dn - base[idx]) > 2) return;
                starts[idx] = dn;
                flags[idx] = 1;
            });
            for (let i = 1; i < monthCount; i++) {
                if (flags[i]) continue;
                const diff = starts[i] - starts[i - 1];
                if (diff < 29) starts[i] = starts[i - 1] + 29;
                else if (diff > 30) starts[i] = starts[i - 1] + 30;
            }
            for (let i = monthCount - 2; i >= 0; i--) {
                if (flags[i]) continue;
                const diff = starts[i + 1] - starts[i];
                if (diff < 29) starts[i] = starts[i + 1] - 29;
                else if (diff > 30) starts[i] = starts[i + 1] - 30;
            }
            mabimsCache = { starts, flags, minYear, monthCount, dbOverrides: hijriCfg.dbOverrides || {} };
            return mabimsCache;
        };

        const resolveHijriSeason = isoDate => {
            const hijriCfg = config.hijri || {};
            const monthNames = hijriCfg.monthNames || {};
            const serviceLabels = hijriCfg.serviceLabels || { ZISWAF: 'ZISWAF', RAMADAN: 'Amaliyah Ramadan', QURBAN: 'Amaliyah Qurban' };
            const dn = isoToDayNum(isoDate);
            let day = 0, month = 0, year = 0, sourceLabel = 'Hisab kriteria MABIMS';

            const state = dn !== null ? getMabimsState(hijriCfg) : null;
            if (state && dn >= state.starts[0]) {
                let lo = 0, hi = state.monthCount - 1;
                while (lo < hi) {
                    const mid = (lo + hi + 1) >> 1;
                    if (state.starts[mid] <= dn) lo = mid;
                    else hi = mid - 1;
                }
                const hd = dn - state.starts[lo] + 1;
                if (hd <= 30 && (lo < state.monthCount - 1 || hd <= 29)) {
                    day = hd;
                    month = (lo % 12) + 1;
                    year = state.minYear + Math.floor(lo / 12);
                    const exact = state.flags[lo] === 1 && (hd <= 29 || state.flags[lo + 1] === 1);
                    const key = year + '-' + month;
                    sourceLabel = state.dbOverrides[key]
                        ? 'Koreksi Sidang Isbat (DB)'
                        : (exact ? 'Kalender Pemerintah (Kemenag RI)' : 'Hisab kriteria MABIMS (Kemenag)');
                }
            }

            if (!month && dn !== null) {
                try {
                    const dt = new Date(String(isoDate) + 'T12:00:00+07:00');
                    const parts = new Intl.DateTimeFormat('en-US-u-ca-islamic-umalqura', {
                        timeZone: 'Asia/Jakarta',
                        day: 'numeric',
                        month: 'numeric',
                        year: 'numeric',
                    }).formatToParts(dt);
                    parts.forEach(p => {
                        if (p.type === 'day') day = parseInt(p.value, 10) || 0;
                        if (p.type === 'month') month = parseInt(p.value, 10) || 0;
                        if (p.type === 'year') year = parseInt(p.value, 10) || 0;
                    });
                    sourceLabel = 'Perkiraan Kalender Hijriah';
                } catch (e) {
                    month = 0;
                }
            }

            const monthName = monthNames[month] || monthNames[String(month)] || '';
            const label = (day && monthName && year) ? (day + ' ' + monthName + ' ' + year + ' H') : 'Tanggal tidak valid';
            let season = 'ZISWAF';
            let allowed = ['ZISWAF'];
            if (month === 9) {
                season = 'RAMADAN';
                allowed = ['RAMADAN', 'ZISWAF'];
            } else if (month === 11 || month === 12) {
                season = 'QURBAN';
                allowed = ['QURBAN', 'ZISWAF'];
            }
            return {
                label,
                month,
                sourceLabel,
                season,
                defaultService: season,
                defaultLabel: serviceLabels[season] || season,
                allowed,
            };
        };

        const syncHijriSeason = (forceDefaultSwitch, preserveInitial) => {
            if (!dateInp) return false;
            const info = resolveHijriSeason(dateInp.value);
            if (hijriTextEl) {
                hijriTextEl.textContent = info.label + ' · ' + info.defaultLabel;
            }
            if (hijriInfoEl) {
                hijriInfoEl.setAttribute('title', info.sourceLabel);
                hijriInfoEl.classList.remove(
                    'border-emerald-200', 'bg-emerald-50', 'text-emerald-900',
                    'border-amber-200', 'bg-amber-50', 'text-amber-900',
                    'border-blue-200', 'bg-blue-50', 'text-blue-900'
                );
                if (info.season === 'RAMADAN') {
                    hijriInfoEl.classList.add('border-emerald-200', 'bg-emerald-50', 'text-emerald-900');
                } else if (info.season === 'QURBAN') {
                    hijriInfoEl.classList.add('border-amber-200', 'bg-amber-50', 'text-amber-900');
                } else {
                    hijriInfoEl.classList.add('border-blue-200', 'bg-blue-50', 'text-blue-900');
                }
            }

            if (!serviceSel) return false;
            const isOverride = !!(overrideCb && overrideCb.checked);
            const prevValue = serviceSel.value;
            const seasonalCodes = Array.isArray((config.hijri || {}).seasonalCodes)
                ? config.hijri.seasonalCodes
                : ['RAMADAN', 'QURBAN'];

            Array.from(serviceSel.options).forEach(opt => {
                const isSeasonal = seasonalCodes.includes(opt.value);
                const isAllowed = !isSeasonal || info.allowed.includes(opt.value);
                const keepSaved = preserveInitial && config.isEdit && opt.value === prevValue;
                opt.disabled = !(isOverride || isAllowed || keepSaved);
            });

            if (!isOverride && !preserveInitial) {
                const currentOpt = Array.from(serviceSel.options).find(o => o.value === prevValue);
                const currentAllowed = currentOpt && !currentOpt.disabled;
                if (forceDefaultSwitch || !currentAllowed) {
                    const preferred = Array.from(serviceSel.options).find(o => o.value === info.defaultService && !o.disabled)
                        || Array.from(serviceSel.options).find(o => !o.disabled);
                    if (preferred && preferred.value !== prevValue) {
                        serviceSel.value = preferred.value;
                        return true;
                    }
                }
            }
            if (serviceHintEl) {
                serviceHintEl.textContent = info.season === 'RAMADAN'
                    ? 'Bulan Ramadan: Amaliyah Ramadan (Zakat Fitrah & Fidyah), ZISWAF, dan layanan tambahan tersedia.'
                    : (info.season === 'QURBAN'
                        ? "Bulan Dzulqa'dah/Dzulhijjah: Amaliyah Qurban, ZISWAF, dan layanan tambahan tersedia."
                        : 'Bulan reguler: ZISWAF & layanan tambahan tersedia (Amaliyah Ramadan/Qurban mengikuti musim Hijriah).');
            }
            return false;
        };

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
            const buildCampaignSelect = (selectedId) => {
                const campSel = document.createElement('select');
                campSel.name = 'items[' + idx + '][campaign_id]';
                campSel.className = selectCls;
                campSel.setAttribute('data-row-campaign', '1');
                campSel.add(new Option('Tanpa campaign', ''));
                const list = Array.isArray(config.campaigns) ? config.campaigns : [];
                const selStr = String(selectedId || '');
                list.forEach(cp => {
                    const cpIdStr = String(cp.id);
                    const cpSvc = String(cp.service_code || '').toUpperCase();
                    const isSelected = selStr !== '' && selStr === cpIdStr;
                    const matchesSvc = cpSvc === '' || cpSvc === 'ALL' || cpSvc === svc;
                    const isActive = String(cp.status || 'ACTIVE').toUpperCase() === 'ACTIVE';
                    if ((isActive && matchesSvc) || isSelected) {
                        const opt = new Option(cp.name, cpIdStr);
                        if (cp.akad_item_code) {
                            opt.setAttribute('data-akad-code', String(cp.akad_item_code));
                        }
                        if (isSelected) opt.selected = true;
                        campSel.add(opt);
                    }
                });
                return campSel;
            };
            const campSel = buildCampaignSelect(data.campaign_id || '');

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
                    createField('Campaign (Opsional)', campSel),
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
                    createField('Campaign (Opsional)', campSel),
                    createField('Harga per Ekor (Rp) *', priceInp),
                    createField('Jumlah *', qtyInp)
                );
                card.append(head, grid, sub);
            } else {
                // Regular services (ZISWAF, RAMADAN, and any dynamic DB services) — grouped by pillar
                grid.className = 'grid grid-cols-1 gap-3 md:grid-cols-[minmax(0,1.25fr)_minmax(0,1.05fr)_minmax(0,0.85fr)]';
                const akadSel = document.createElement('select');
                akadSel.name = 'items[' + idx + '][code]';
                akadSel.className = selectCls;
                akadSel.setAttribute('data-row-code', '1');
                akadSel.required = true;
                akadSel.add(new Option('Pilih Jenis Akad', ''));
                const grouped = (config.serviceItemsGrouped && Array.isArray(config.serviceItemsGrouped[svc])) ? config.serviceItemsGrouped[svc] : [];
                if (grouped.length > 0) {
                    grouped.forEach(group => {
                        const items = Array.isArray(group.items) ? group.items : [];
                        if (items.length === 0) return;
                        const og = document.createElement('optgroup');
                        og.label = group.group_label || group.group_code || '';
                        items.forEach(it => {
                            const opt = new Option(it.name, it.code);
                            if (String(data.code || '') === String(it.code)) opt.selected = true;
                            og.appendChild(opt);
                        });
                        akadSel.appendChild(og);
                    });
                } else {
                    const akadItems = (config.serviceItems && config.serviceItems[svc]) || {};
                    Object.entries(akadItems).forEach(([k, label]) => {
                        const opt = new Option(label, k);
                        if (String(data.code || '') === k) opt.selected = true;
                        akadSel.add(opt);
                    });
                }

                // Auto-select specific akad when choosing a campaign that pins one (if akad not yet picked)
                campSel.addEventListener('change', () => {
                    const opt = campSel.selectedOptions && campSel.selectedOptions[0];
                    const wantedAkad = opt ? String(opt.getAttribute('data-akad-code') || '').toUpperCase() : '';
                    if (wantedAkad && !akadSel.value && Array.from(akadSel.options).some(o => o.value === wantedAkad)) {
                        akadSel.value = wantedAkad;
                    }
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
                    createField('Campaign (Opsional)', campSel),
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
                    : 'Tambahkan item setoran dengan pilihan campaign (opsional), jenis akad, dan nominal penuh ke LAZ (tanpa % LAZ).';
            }
            rowsWrap.replaceChildren();
            rowSeq = 0;
            const list = Array.isArray(seeds) && seeds.length > 0 ? seeds : [{}];
            list.forEach(s => addRow(s));
        };

        if (addBtn) {
            addBtn.addEventListener('click', () => addRow({}));
        }
        if (dateInp) {
            dateInp.addEventListener('change', () => {
                if (syncHijriSeason(true, false)) {
                    rebuildRows([]);
                }
            });
        }
        if (overrideCb) {
            overrideCb.addEventListener('change', () => {
                if (syncHijriSeason(false, false)) {
                    rebuildRows([]);
                }
            });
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

        syncHijriSeason(false, !!config.isEdit);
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

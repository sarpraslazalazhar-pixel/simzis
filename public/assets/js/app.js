(function () {
    document.documentElement.classList.add('js');

    const CSRF_INPUT_NAME = 'csrf_mpz_token';
    const APP_ASSET_VERSION = '4.15-9.15-7-4';
    const SIDEBAR_COLLAPSE_KEY = 'mpz_sidebar_collapsed';
    let lastDialogTrigger = null;
    let sidebarTipEl = null;

    function getSidebarCollapseBtn() {
        return document.getElementById('sidebarCollapseBtn');
    }

    function syncSidebarCollapseUi(collapsed) {
        document.documentElement.classList.toggle('sidebar-collapsed', collapsed);
        const btn = getSidebarCollapseBtn();
        if (btn) {
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            const label = collapsed ? 'Perluas sidebar' : 'Perkecil sidebar';
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label + ' (Ctrl+B)');
        }
        if (!collapsed) {
            hideSidebarTooltip();
        }
    }

    function toggleSidebarCollapse() {
        if (window.innerWidth < 960) {
            return;
        }
        const next = !document.documentElement.classList.contains('sidebar-collapsed');
        syncSidebarCollapseUi(next);
        try {
            if (next) {
                localStorage.setItem(SIDEBAR_COLLAPSE_KEY, '1');
            } else {
                localStorage.removeItem(SIDEBAR_COLLAPSE_KEY);
            }
        } catch (e) {}
        announceStatus(next ? 'Sidebar diperkecil.' : 'Sidebar diperluas.');
        window.setTimeout(function () {
            window.dispatchEvent(new Event('resize'));
        }, 220);
    }

    function ensureSidebarTooltip() {
        if (!sidebarTipEl) {
            sidebarTipEl = document.createElement('div');
            sidebarTipEl.id = 'sidebarTooltip';
            sidebarTipEl.className = 'sidebar-tooltip';
            sidebarTipEl.setAttribute('role', 'tooltip');
            sidebarTipEl.setAttribute('aria-hidden', 'true');
            document.body.appendChild(sidebarTipEl);
        }
        return sidebarTipEl;
    }

    function showSidebarTooltip(target) {
        if (!target || window.innerWidth < 960 || !document.documentElement.classList.contains('sidebar-collapsed')) {
            return;
        }
        const label = target.getAttribute('data-sidebar-tip') || '';
        if (!label) {
            return;
        }
        const tip = ensureSidebarTooltip();
        const rect = target.getBoundingClientRect();
        tip.textContent = label;
        tip.style.left = (rect.right + 12) + 'px';
        tip.style.top = (rect.top + (rect.height / 2)) + 'px';
        tip.classList.add('is-visible');
        tip.setAttribute('aria-hidden', 'false');
    }

    function hideSidebarTooltip() {
        if (!sidebarTipEl) {
            return;
        }
        sidebarTipEl.classList.remove('is-visible');
        sidebarTipEl.setAttribute('aria-hidden', 'true');
    }

    function getMetaCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    function syncCsrfToken(token) {
        if (!token) {
            return;
        }
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) {
            meta.setAttribute('content', token);
        }
        document.querySelectorAll('input[name="' + CSRF_INPUT_NAME + '"]').forEach(function (input) {
            input.value = token;
        });
    }

    function generateRandomPassword(length) {
        const sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#$%^&*-_=+'];
        const all = sets.join('');
        const pick = function (set) {
            const buf = new Uint32Array(1);
            window.crypto.getRandomValues(buf);
            return set[buf[0] % set.length];
        };
        const chars = sets.map(pick);
        while (chars.length < length) {
            chars.push(pick(all));
        }
        for (let i = chars.length - 1; i > 0; i--) {
            const j = (function () {
                const buf = new Uint32Array(1);
                window.crypto.getRandomValues(buf);
                return buf[0] % (i + 1);
            })();
            const tmp = chars[i];
            chars[i] = chars[j];
            chars[j] = tmp;
        }
        return chars.join('');
    }

    function announceStatus(message) {
        const sr = document.getElementById('sr-status');
        if (!sr) {
            return;
        }
        sr.textContent = '';
        setTimeout(function () {
            sr.textContent = message;
        }, 20);
    }

    function getSidebarEls() {
        return {
            sidebar: document.getElementById('appSidebar'),
            toggleBtn: document.getElementById('sidebarToggleBtn'),
            closeBtn: document.getElementById('sidebarCloseBtn'),
            backdrop: document.getElementById('sidebarBackdrop'),
        };
    }

    function setSidebarOpen(open, restoreFocus) {
        const els = getSidebarEls();
        if (!els.sidebar || !els.backdrop) {
            return;
        }
        els.sidebar.classList.toggle('is-open', open);
        els.backdrop.classList.toggle('is-open', open);
        if (els.toggleBtn) {
            els.toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        if (open) {
            if (els.closeBtn) {
                els.closeBtn.focus();
            }
        } else if (restoreFocus && els.toggleBtn && els.toggleBtn.offsetParent !== null) {
            els.toggleBtn.focus();
        }
    }

    function syncActiveSidebarLink(menuKey) {
        if (!menuKey) {
            return;
        }
        document.querySelectorAll('#appSidebar [data-menu-key]').forEach(function (link) {
            const isActive = link.getAttribute('data-menu-key') === menuKey;
            link.classList.toggle('is-active', isActive);
            link.classList.toggle('bg-royal-blue', isActive);
            link.classList.toggle('text-white', isActive);
            link.classList.toggle('text-slate-300', !isActive);
            link.classList.toggle('hover:bg-white/10', !isActive);
            link.classList.toggle('hover:text-white', !isActive);
            if (isActive) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
            const icon = link.querySelector('.ms-icon');
            if (icon) {
                icon.classList.toggle('is-filled', isActive);
                icon.classList.toggle('text-white', isActive);
                icon.classList.toggle('text-slate-300', !isActive);
            }
        });
    }

    function syncSearchClearButtons(scope) {
        (scope || document).querySelectorAll('.search-inline').forEach(function (wrap) {
            const input = wrap.querySelector('input[type="search"]');
            const clearBtn = wrap.querySelector('[data-search-clear]');
            if (!input || !clearBtn) {
                return;
            }
            clearBtn.classList.toggle('is-hidden', input.value.trim() === '');
        });
    }

    function submitFilterForm(form) {
        if (!form) {
            return;
        }
        if (window.htmx && typeof window.htmx.trigger === 'function') {
            window.htmx.trigger(form, 'submit');
        } else {
            form.submit();
        }
    }

    function initDynamicControls(root) {
        const scope = root || document;

        syncSearchClearButtons(scope);

        scope.querySelectorAll('select[data-add-dialog]').forEach(function (select) {
            if (select.dataset.addDialogBound) {
                return;
            }
            select.dataset.addDialogBound = '1';
            let previous = select.value;

            select.addEventListener('change', function () {
                if (!select.selectedOptions[0]?.hasAttribute('data-add-option')) {
                    previous = select.value;
                    return;
                }
                select.value = previous;
                openDialog(document.getElementById(select.dataset.addDialog), select);
            }, true);
        });

        const categorySelect = scope.querySelector('#category_id');
        const leaderTitleInput = scope.querySelector('#leader_title');
        if (categorySelect && leaderTitleInput && !categorySelect.dataset.mpzBound) {
            categorySelect.dataset.mpzBound = '1';
            const syncMeta = function () {
                const option = categorySelect.options[categorySelect.selectedIndex];
                if (!option) {
                    return;
                }
                const suggestedTitle = option.getAttribute('data-leader-title');
                if (suggestedTitle && leaderTitleInput.getAttribute('data-dirty') !== '1') {
                    leaderTitleInput.value = suggestedTitle;
                }
                const group = option.getAttribute('data-entity-group') || '';
                scope.querySelectorAll('[data-meta-group]').forEach(function (el) {
                    const groups = (el.getAttribute('data-meta-group') || '').split(',');
                    el.classList.toggle('is-hidden', groups.indexOf(group) === -1 && group !== '');
                });
            };
            categorySelect.addEventListener('change', syncMeta);
            leaderTitleInput.addEventListener('input', function () {
                leaderTitleInput.setAttribute('data-dirty', '1');
            });
            if (categorySelect.value !== '') {
                syncMeta();
            }
        }

        scope.querySelectorAll('[data-scope-controller]').forEach(function (selectEl) {
            if (selectEl.dataset.mpzBound) {
                return;
            }
            selectEl.dataset.mpzBound = '1';
            const prefix = selectEl.getAttribute('data-scope-controller');
            const container = selectEl.closest('form') || document;
            const unitWrap = container.querySelector('[data-scope-target="' + prefix + '-unit"]');
            const regionWrap = container.querySelector('[data-scope-target="' + prefix + '-region"]');
            const groupWrap = container.querySelector('[data-scope-target="' + prefix + '-group"]');

            const syncScope = function () {
                const val = selectEl.value;
                if (unitWrap) {
                    unitWrap.classList.toggle('is-hidden', val !== 'UNIT');
                }
                if (regionWrap) {
                    regionWrap.classList.toggle('is-hidden', val !== 'REGION');
                }
                if (groupWrap) {
                    groupWrap.classList.toggle('is-hidden', val !== 'GROUP');
                }
            };

            selectEl.addEventListener('change', syncScope);
            syncScope();
        });

        scope.querySelectorAll('[data-region-units-form]').forEach(function (formEl) {
            if (formEl.dataset.regionUnitsBound) {
                return;
            }
            formEl.dataset.regionUnitsBound = '1';
            const searchEl = formEl.querySelector('[data-region-unit-search]');
            const countEl = formEl.querySelector('[data-region-unit-count]');
            const items = formEl.querySelectorAll('[data-region-unit-item]');
            const syncCount = function () {
                if (countEl) {
                    countEl.textContent = String(formEl.querySelectorAll('[data-region-unit-check]:checked').length);
                }
            };
            if (searchEl) {
                searchEl.addEventListener('input', function () {
                    const q = searchEl.value.trim().toLowerCase();
                    items.forEach(function (row) {
                        const hay = row.getAttribute('data-search') || '';
                        row.classList.toggle('hidden', q !== '' && hay.indexOf(q) === -1);
                    });
                });
            }
            formEl.addEventListener('change', function (e) {
                if (e.target && e.target.matches('[data-region-unit-check]')) {
                    const row = e.target.closest('[data-region-unit-item]');
                    if (row) {
                        row.classList.toggle('bg-soft-blue/40', e.target.checked);
                    }
                    syncCount();
                }
            });
            syncCount();
        });

        scope.querySelectorAll('[data-school-aff-select]').forEach(function (sel) {
            if (sel.dataset.schoolAffBound) {
                return;
            }
            sel.dataset.schoolAffBound = '1';
            const form = sel.closest('form');
            const wrap = form ? form.querySelector('[data-school-internal-wrap]') : null;
            const intSel = wrap ? wrap.querySelector('select') : null;
            const syncAff = function () {
                const isInt = sel.value === 'INTERNAL';
                if (wrap) {
                    wrap.classList.toggle('hidden', !isInt);
                }
                if (intSel) {
                    intSel.required = isInt;
                    intSel.disabled = !isInt;
                }
            };
            sel.addEventListener('change', syncAff);
            syncAff();
        });

        const getSelectedSchoolIds = function () {
            const set = new Set();
            document.querySelectorAll('[data-school-check]:checked').forEach(function (cb) {
                if (cb.value) {
                    set.add(cb.value);
                }
            });
            return Array.from(set);
        };
        const syncSchoolBulkBar = function () {
            const bar = document.getElementById('school-bulk-bar');
            const cnt = document.getElementById('school-bulk-count');
            const ids = getSelectedSchoolIds();
            if (cnt) {
                cnt.textContent = String(ids.length);
            }
            if (bar) {
                bar.classList.toggle('hidden', ids.length === 0);
            }
        };
        scope.querySelectorAll('[data-school-check]').forEach(function (cb) {
            if (cb.dataset.schChkBound) {
                return;
            }
            cb.dataset.schChkBound = '1';
            cb.addEventListener('change', function () {
                document.querySelectorAll('[data-school-check][value="' + CSS.escape(cb.value) + '"]').forEach(function (other) {
                    other.checked = cb.checked;
                });
                syncSchoolBulkBar();
            });
        });
        scope.querySelectorAll('[data-school-check-all]').forEach(function (allCb) {
            if (allCb.dataset.schAllBound) {
                return;
            }
            allCb.dataset.schAllBound = '1';
            allCb.addEventListener('change', function () {
                const results = document.getElementById('schools-results');
                if (!results) {
                    return;
                }
                results.querySelectorAll('[data-school-check]').forEach(function (cb) {
                    cb.checked = allCb.checked;
                });
                syncSchoolBulkBar();
            });
        });
        syncSchoolBulkBar();

        scope.querySelectorAll('[data-role-access-form]').forEach(function (form) {
            if (form.dataset.roleAccessBound) {
                return;
            }
            form.dataset.roleAccessBound = '1';

            let roleDefaults = {};
            try {
                roleDefaults = JSON.parse(form.getAttribute('data-role-defaults') || '{}') || {};
            } catch (e) {
                roleDefaults = {};
            }

            const roleSelect = form.querySelector('[data-role-select]');
            const superBanner = form.querySelector('[data-super-banner]');
            const koordBanner = form.querySelector('[data-koord-banner]');
            const matrixWrap = form.querySelector('[data-menu-matrix]');
            const koordWrap = form.querySelector('[data-koord-units-wrap]');
            const koordSelect = form.querySelector('[data-koord-unit-select]');
            const rows = Array.from(form.querySelectorAll('[data-menu-row]'));

            const getRoleMeta = function () {
                if (!roleSelect) {
                    return { code: '', scope: 'GLOBAL' };
                }
                const val = roleSelect.value || '';
                const opt = val !== ''
                    ? roleSelect.querySelector('option[value="' + CSS.escape(val) + '"]')
                    : roleSelect.options[roleSelect.selectedIndex];
                const code = opt ? (opt.getAttribute('data-role-code') || '') : '';
                const scopeAttr = opt ? (opt.getAttribute('data-role-scope') || '') : '';
                const scope = scopeAttr !== '' ? scopeAttr.toUpperCase() : (code === 'koordinator_regional' ? 'REGIONAL' : 'GLOBAL');
                return { code, scope };
            };
            const koordRegionSelect = form.querySelector('[data-koord-region-select]');

            const applyModes = function (modesMap) {
                const map = modesMap && typeof modesMap === 'object' ? modesMap : {};
                rows.forEach(function (row) {
                    const key = row.getAttribute('data-menu-row') || '';
                    const hasRead = row.getAttribute('data-has-read') === '1';
                    const hasManage = row.getAttribute('data-has-manage') === '1';
                    let mode = String(map[key] || 'none').toLowerCase();
                    if (mode === 'manage' && !hasManage) {
                        mode = hasRead ? 'read' : 'none';
                    } else if (mode === 'read' && !hasRead) {
                        mode = 'none';
                    } else if (mode !== 'read' && mode !== 'manage') {
                        mode = 'none';
                    }
                    const targetRadio = row.querySelector('input[data-mode-radio="' + mode + '"]');
                    if (targetRadio) {
                        targetRadio.checked = true;
                    }
                });
            };

            const syncRoleAccess = function (shouldApplyDefaults) {
                const roleMeta = getRoleMeta();
                const roleCode = roleMeta.code;
                const isSuper = roleCode === 'super_admin';
                const isKoord = roleMeta.scope === 'REGIONAL' || roleCode === 'koordinator_regional';

                if (shouldApplyDefaults && roleDefaults[roleCode]) {
                    applyModes(roleDefaults[roleCode]);
                }

                if (superBanner) {
                    superBanner.classList.toggle('hidden', !isSuper);
                }
                if (koordBanner) {
                    koordBanner.classList.toggle('hidden', !isKoord);
                }
                if (matrixWrap) {
                    matrixWrap.classList.toggle('hidden', isSuper);
                }
                if (koordWrap) {
                    koordWrap.classList.toggle('hidden', !isKoord);
                }
                if (koordRegionSelect) {
                    koordRegionSelect.disabled = !isKoord;
                    if (koordRegionSelect.tomselect) {
                        if (isKoord) {
                            koordRegionSelect.tomselect.enable();
                        } else {
                            koordRegionSelect.tomselect.disable();
                        }
                    }
                }
                if (koordSelect) {
                    koordSelect.disabled = !isKoord;
                    if (koordSelect.tomselect) {
                        if (isKoord) {
                            koordSelect.tomselect.enable();
                        } else {
                            koordSelect.tomselect.disable();
                        }
                    }
                    if (!isKoord && koordWrap) {
                        const err = koordWrap.querySelector('[data-unit-error]');
                        if (err) {
                            err.textContent = '';
                            err.classList.add('hidden');
                        }
                    }
                }

                rows.forEach(function (row) {
                    const superOnly = row.getAttribute('data-superadmin-only') === '1';
                    const koordAllowed = row.getAttribute('data-koord-allowed') === '1';
                    const hasRead = row.getAttribute('data-has-read') === '1';
                    const noneRadio = row.querySelector('input[data-mode-radio="none"]');
                    const readRadio = row.querySelector('input[data-mode-radio="read"]');
                    const manageRadio = row.querySelector('input[data-mode-radio="manage"]');
                    const koordNote = row.querySelector('[data-row-lock-note="koord"]');

                    const rowLocked = isSuper || superOnly || (isKoord && !koordAllowed);
                    if (noneRadio) {
                        noneRadio.disabled = rowLocked;
                    }
                    if (readRadio) {
                        readRadio.disabled = rowLocked;
                    }
                    if (manageRadio) {
                        manageRadio.disabled = rowLocked || isKoord;
                    }
                    if (koordNote) {
                        koordNote.classList.toggle('hidden', !(isKoord && !koordAllowed && !superOnly));
                    }

                    if (!isSuper && (superOnly || (isKoord && !koordAllowed))) {
                        if (noneRadio) {
                            noneRadio.checked = true;
                        }
                    } else if (isKoord && manageRadio && manageRadio.checked) {
                        if (hasRead && readRadio) {
                            readRadio.checked = true;
                        } else if (noneRadio) {
                            noneRadio.checked = true;
                        }
                    }
                });
            };

            form._applyMenuModes = applyModes;
            form._syncRoleAccess = syncRoleAccess;

            if (roleSelect) {
                roleSelect.addEventListener('change', function () {
                    syncRoleAccess(true);
                });
            }

            syncRoleAccess(false);
        });

        scope.querySelectorAll('[data-rule-scope-select]').forEach(function (sel) {
            if (sel.dataset.ruleScopeBound) {
                return;
            }
            sel.dataset.ruleScopeBound = '1';
            const prefix = sel.getAttribute('data-rule-scope-select') || '';
            const matrix = scope.querySelector('[data-rules-matrix="' + CSS.escape(prefix) + '"]');
            if (!matrix) {
                return;
            }
            const syncRuleScope = function () {
                const mode = String(sel.value || 'GLOBAL').toUpperCase();
                matrix.querySelectorAll('[data-rule-row]').forEach(function (row) {
                    const superOnly = row.getAttribute('data-super-only') === '1';
                    const koordOk = row.getAttribute('data-koord-ok') === '1';
                    const unitOk = row.getAttribute('data-unit-ok') === '1';
                    const hasRead = row.getAttribute('data-has-read') === '1';
                    const hasManage = row.getAttribute('data-has-manage') === '1';
                    const noneR = row.querySelector('input[data-rule-mode="none"]');
                    const readR = row.querySelector('input[data-rule-mode="read"]');
                    const manageR = row.querySelector('input[data-rule-mode="manage"]');
                    if (noneR) {
                        noneR.disabled = superOnly;
                    }
                    if (readR) {
                        readR.disabled = superOnly || !hasRead || (mode === 'REGIONAL' && !koordOk) || (mode === 'UNIT' && !unitOk);
                    }
                    if (manageR) {
                        manageR.disabled = superOnly || !hasManage || mode === 'REGIONAL' || (mode === 'UNIT' && !unitOk);
                    }
                    if (readR && readR.checked && readR.disabled && noneR) {
                        noneR.checked = true;
                    }
                    if (manageR && manageR.checked && manageR.disabled) {
                        if (readR && !readR.disabled) {
                            readR.checked = true;
                        } else if (noneR) {
                            noneR.checked = true;
                        }
                    }
                });
            };
            sel.addEventListener('change', syncRuleScope);
            syncRuleScope();
        });

        scope.querySelectorAll('[data-percent-bps-form]').forEach(function (form) {
            if (form.dataset.percentBound) {
                return;
            }
            form.dataset.percentBound = '1';
            const input = form.querySelector('[data-percent-input]');
            const preview = form.querySelector('[data-percent-preview]');
            if (!input || !preview) {
                return;
            }
            const formatIdPct = function (bps) {
                const whole = Math.floor(bps / 100);
                const frac = bps % 100;
                if (frac === 0) {
                    return whole + '%';
                }
                const fracStr = String(frac).padStart(2, '0').replace(/0+$/, '');
                return whole + ',' + fracStr + '%';
            };
            const syncPreview = function () {
                const raw = input.value.replace(/%/g, '').replace(/\s+/g, '').replace(',', '.');
                if (raw === '') {
                    preview.textContent = 'Masukkan angka 0 sampai 100 (maks. 2 desimal).';
                    preview.classList.remove('text-err-ink');
                    return;
                }
                if (!/^\d{1,3}(?:\.\d{1,2})?$/.test(raw)) {
                    preview.textContent = 'Format tidak valid — contoh: 12,5 atau 20.';
                    preview.classList.add('text-err-ink');
                    return;
                }
                const parts = raw.split('.');
                const bps = (parseInt(parts[0], 10) * 100) + parseInt((parts[1] || '').padEnd(2, '0'), 10);
                if (bps < 0 || bps > 10000) {
                    preview.textContent = 'Persentase harus di antara 0% sampai 100%.';
                    preview.classList.add('text-err-ink');
                    return;
                }
                const retBps = 10000 - bps;
                const bpsLabel = String(bps).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                preview.textContent = 'Kembali ke Mitra: ' + formatIdPct(retBps) + ' · ' + bpsLabel + ' bps';
                preview.classList.remove('text-err-ink');
            };
            input.addEventListener('input', syncPreview);
            syncPreview();
        });

        scope.querySelectorAll('[data-onb-decision-form]').forEach(function (form) {
            if (form.dataset.onbDecisionBound) {
                return;
            }
            form.dataset.onbDecisionBound = '1';
            const decisionSel = form.querySelector('[data-onb-decision-select]');
            const affBox = form.querySelector('[data-onb-aff-box]');
            const affSel = form.querySelector('[data-onb-aff-select]');
            const internalWrap = form.querySelector('[data-onb-internal-wrap]');
            const internalSel = form.querySelector('[data-onb-internal-select]');

            const syncOnbDecision = function () {
                const isApprove = !decisionSel || decisionSel.value === 'APPROVED';
                if (affBox) {
                    affBox.hidden = !isApprove;
                }
                if (affSel) {
                    affSel.disabled = !isApprove;
                    affSel.required = isApprove;
                }
                const isInternal = isApprove && affSel && affSel.value === 'INTERNAL';
                if (internalWrap) {
                    internalWrap.hidden = !isInternal;
                }
                if (internalSel) {
                    internalSel.disabled = !isInternal;
                    internalSel.required = isInternal;
                    if (!isInternal) {
                        internalSel.value = '';
                    }
                }
            };

            if (decisionSel) {
                decisionSel.addEventListener('change', syncOnbDecision);
            }
            if (affSel) {
                affSel.addEventListener('change', syncOnbDecision);
            }
            syncOnbDecision();
        });

        const onboardingUnit = scope.querySelector('#onboarding_unit_id');
        const proposedWrap = scope.querySelector('#proposed_unit_wrap');
        if (onboardingUnit && proposedWrap && !onboardingUnit.dataset.mpzBound) {
            onboardingUnit.dataset.mpzBound = '1';
            const syncOnboardingUnit = function () {
                proposedWrap.classList.toggle('is-hidden', onboardingUnit.value !== '');
            };
            onboardingUnit.addEventListener('change', syncOnboardingUnit);
            syncOnboardingUnit();
        }

        scope.querySelectorAll('[data-pic-mode-controller]').forEach(function (container) {
            if (container.dataset.picModeBound) {
                return;
            }
            container.dataset.picModeBound = '1';
            const syncPicMode = function () {
                const checked = container.querySelector('input[type="radio"]:checked');
                const mode = checked ? checked.value : 'none';
                container.querySelectorAll('.mpz-mode-card').forEach(function (card) {
                    const radio = card.querySelector('input[type="radio"]');
                    card.classList.toggle('is-selected', Boolean(radio && radio.checked));
                });
                container.querySelectorAll('[data-pic-panel]').forEach(function (panel) {
                    const modes = (panel.getAttribute('data-pic-modes') || '').split(',');
                    const active = modes.indexOf(mode) !== -1;
                    panel.hidden = !active;
                    panel.querySelectorAll('input, select, textarea').forEach(function (field) {
                        field.disabled = !active;
                        if (field.hasAttribute('data-pic-required')) {
                            field.required = active;
                        }
                        if (!active) {
                            field.removeAttribute('aria-invalid');
                        }
                    });
                });
            };
            container.addEventListener('change', function (event) {
                if (event.target && event.target.type === 'radio') {
                    syncPicMode();
                }
            });
            syncPicMode();
        });

        const mpzPicNameInput = scope.querySelector('[data-sync-pic-source="name"], #pic_name');
        const mpzEmailInput = scope.querySelector('[data-sync-pic-source="email"], #email');
        const picSyncName = scope.querySelector('[data-pic-sync="name"]');
        const picSyncEmail = scope.querySelector('[data-pic-sync="email"]');
        if (mpzPicNameInput && picSyncName && !picSyncName.dataset.syncBound) {
            picSyncName.dataset.syncBound = '1';
            picSyncName.addEventListener('input', function () {
                picSyncName.setAttribute('data-dirty', picSyncName.value.trim() !== '' ? '1' : '0');
            });
            const mirrorPicName = function () {
                if (picSyncName.getAttribute('data-dirty') !== '1') {
                    picSyncName.value = mpzPicNameInput.value;
                }
            };
            mpzPicNameInput.addEventListener('input', mirrorPicName);
            mirrorPicName();
        }
        if (mpzEmailInput && picSyncEmail && !picSyncEmail.dataset.syncBound) {
            picSyncEmail.dataset.syncBound = '1';
            picSyncEmail.addEventListener('input', function () {
                picSyncEmail.setAttribute('data-dirty', picSyncEmail.value.trim() !== '' ? '1' : '0');
            });
            const mirrorPicEmail = function () {
                if (picSyncEmail.getAttribute('data-dirty') !== '1') {
                    picSyncEmail.value = mpzEmailInput.value;
                }
            };
            mpzEmailInput.addEventListener('input', mirrorPicEmail);
            mirrorPicEmail();
        }

        scope.querySelectorAll('select[data-tom-select="1"]').forEach(function (selectEl) {
            if (selectEl.tomselect) {
                // Self-heal: if an htmx settle restored the original attributes, hide the native select again.
                if (!selectEl.classList.contains('ts-hidden-accessible')) {
                    selectEl.classList.add('tomselected', 'ts-hidden-accessible');
                    selectEl.setAttribute('tabindex', '-1');
                }
                return;
            }
            if (!window.TomSelect) {
                return;
            }
            const hostDialog = selectEl.closest('dialog');
            const placeholder = selectEl.getAttribute('data-placeholder') || '';
            const wilayahRole = selectEl.getAttribute('data-wilayah-role') || '';
            const isMulti = selectEl.hasAttribute('data-tom-multi') || selectEl.multiple;
            const isMpzPicker = selectEl.hasAttribute('data-mpz-unit-picker');
            const tsConfig = {
                create: false,
                allowEmptyOption: !isMulti,
                maxOptions: isMpzPicker ? 1000 : (wilayahRole === 'city' ? 600 : (wilayahRole ? 250 : 200)),
                placeholder: placeholder,
                dropdownParent: hostDialog || undefined,
                sortField: [{ field: '$order' }],
            };
            if (selectEl.hasAttribute('required')) {
                selectEl.removeAttribute('required');
                selectEl.dataset.mpzRequired = '1';
            }
            if (isMulti) {
                tsConfig.plugins = ['remove_button'];
                tsConfig.hideSelected = true;
                tsConfig.closeAfterSelect = false;
            }
            if (isMpzPicker) {
                const parsedOptions = [];
                const initialItems = [];
                Array.from(selectEl.options).forEach(function (opt) {
                    if (!opt.value && isMulti) {
                        return;
                    }
                    parsedOptions.push({
                        value: opt.value,
                        text: opt.text,
                        meta: opt.getAttribute('data-meta') || '',
                        keywords: opt.getAttribute('data-keywords') || '',
                        accountCount: parseInt(opt.getAttribute('data-account-count') || '0', 10) || 0,
                        picName: opt.getAttribute('data-pic-name') || '',
                        email: opt.getAttribute('data-email') || '',
                    });
                    if (opt.selected && opt.value !== '') {
                        initialItems.push(opt.value);
                    }
                });
                tsConfig.options = parsedOptions;
                if (isMulti) {
                    tsConfig.items = initialItems;
                }
                tsConfig.searchField = ['text', 'keywords', 'meta'];
                tsConfig.render = {
                    option: function (data, escape) {
                        if (!data.value) {
                            return '<div>' + escape(data.text) + '</div>';
                        }
                        const badge = data.accountCount > 0
                            ? '<span class="mpz-opt-badge is-has">' + escape(String(data.accountCount)) + ' akun</span>'
                            : '<span class="mpz-opt-badge is-empty">Belum ada akun</span>';
                        const meta = data.meta
                            ? '<span class="mpz-opt-meta">' + escape(data.meta) + '</span>'
                            : '';
                        return '<div class="mpz-opt-row">'
                            + '<div class="mpz-opt-main"><span class="mpz-opt-title">' + escape(data.text) + '</span>' + meta + '</div>'
                            + badge
                            + '</div>';
                    },
                    item: function (data, escape) {
                        return '<div>' + escape(data.text) + '</div>';
                    },
                    no_results: function () {
                        return '<div class="no-results">Unit MPZ tidak ditemukan</div>';
                    },
                };
            }
            if (wilayahRole === 'city') {
                tsConfig.searchField = ['text', 'province'];
                tsConfig.render = {
                    option: function (data, escape) {
                        const meta = data.showProvince && data.province
                            ? '<span class="wilayah-opt-meta">' + escape(data.province) + '</span>'
                            : '';
                        return '<div>' + escape(data.text) + meta + '</div>';
                    },
                    item: function (data, escape) {
                        return '<div>' + escape(data.text) + '</div>';
                    },
                };
            }
            const ts = new window.TomSelect(selectEl, tsConfig);
            if (selectEl.dataset.mpzRequired === '1') {
                const errorEl = selectEl.parentElement ? selectEl.parentElement.querySelector('[data-unit-error]') : null;
                const clearInvalid = function () {
                    if (ts.items.filter(Boolean).length > 0) {
                        if (errorEl) {
                            errorEl.textContent = '';
                            errorEl.classList.add('hidden');
                        }
                        ts.control.classList.remove('is-invalid');
                    }
                };
                ts.on('item_add', clearInvalid);
                ts.on('change', clearInvalid);
            }
            if (hostDialog) {
                const origPosition = ts.positionDropdown.bind(ts);
                const positionInDialog = function () {
                    if (!ts.isOpen) {
                        return;
                    }
                    const rect = ts.control.getBoundingClientRect();
                    const dd = ts.dropdown;
                    const content = ts.dropdown_content;
                    const gap = 4;
                    const margin = 12;
                    const desired = 216;
                    const spaceBelow = window.innerHeight - rect.bottom - margin;
                    const spaceAbove = rect.top - margin;
                    const openAbove = spaceBelow < desired && spaceAbove > spaceBelow;
                    const maxH = Math.max(120, Math.min(208, (openAbove ? spaceAbove : spaceBelow) - gap));

                    dd.style.position = 'fixed';
                    dd.style.left = rect.left + 'px';
                    dd.style.width = rect.width + 'px';
                    if (content) {
                        content.style.maxHeight = maxH + 'px';
                    }
                    if (openAbove) {
                        const ddHeight = Math.min(dd.offsetHeight || maxH + 12, maxH + 16);
                        dd.style.top = Math.max(margin, rect.top - gap - ddHeight) + 'px';
                        dd.style.bottom = 'auto';
                        dd.setAttribute('data-placement', 'top');
                    } else {
                        dd.style.top = (rect.bottom + gap) + 'px';
                        dd.style.bottom = 'auto';
                        dd.setAttribute('data-placement', 'bottom');
                    }
                };
                ts.positionDropdown = function () {
                    if (hostDialog.open) {
                        positionInDialog();
                    } else {
                        origPosition();
                    }
                };
                const scrollBody = selectEl.closest('.overflow-y-auto');
                const onReposition = function () {
                    if (ts.isOpen) {
                        positionInDialog();
                    }
                };
                ts.on('dropdown_open', function () {
                    positionInDialog();
                    if (scrollBody) {
                        scrollBody.addEventListener('scroll', onReposition, { passive: true });
                    }
                    window.addEventListener('resize', onReposition, { passive: true });
                });
                ts.on('dropdown_close', function () {
                    if (scrollBody) {
                        scrollBody.removeEventListener('scroll', onReposition);
                    }
                    window.removeEventListener('resize', onReposition);
                });
                ts.on('item_add', function () {
                    window.requestAnimationFrame(onReposition);
                });
                ts.on('item_remove', function () {
                    window.requestAnimationFrame(onReposition);
                });
                ts.on('destroy', function () {
                    if (scrollBody) {
                        scrollBody.removeEventListener('scroll', onReposition);
                    }
                    window.removeEventListener('resize', onReposition);
                });
            }
        });

        scope.querySelectorAll('[data-mpz-mitra-controller]').forEach(function (container) {
            if (container.dataset.mitraBound) {
                if (typeof container._syncMitraState === 'function') {
                    container._syncMitraState();
                }
                return;
            }
            container.dataset.mitraBound = '1';

            const form = container.closest('form');
            const primaryRadios = container.querySelectorAll('[data-mitra-primary-group], input[name$="_primary_group"]');
            const schoolWrap = container.querySelector('[data-mitra-school-wrap]');
            const schoolRadios = container.querySelectorAll('input[data-mitra-school-radio]');
            const schoolSelect = container.querySelector('[data-mitra-school-level]');
            const categorySelect = container.querySelector('[data-mitra-category-select]');
            const schoolAutofillWrap = container.querySelector('[data-mitra-school-autofill-wrap]');
            const schoolPicker = container.querySelector('[data-mitra-school-picker]');
            const channelHidden = container.querySelector('[data-mitra-channel-hidden]');
            const externalPanel = container.querySelector('[data-mitra-external-panel]');
            const externalChRadios = container.querySelectorAll('input[data-mitra-external-channel="1"]');
            const singleExtChannelId = container.getAttribute('data-single-external-channel-id') || '';
            const nameLabel = container.querySelector('[data-mitra-name-label]');
            const nameInput = container.querySelector('[data-mitra-name-input]');
            const affRadios = container.querySelectorAll('input[name="affiliation_type"]');
            const internalPanel = container.querySelector('[data-mitra-internal-panel]');
            const internalRadios = container.querySelectorAll('input[name="internal_type"]');

            const setSelectControl = function (el, val) {
                if (!el) {
                    return;
                }
                const next = val === null || val === undefined ? '' : String(val);
                if (el.tomselect) {
                    if (next === '') {
                        el.tomselect.clear(true);
                    } else {
                        el.tomselect.setValue(next, true);
                    }
                } else {
                    el.value = next;
                }
            };

            const syncLeaderFromOption = function (opt) {
                if (!form || !opt) {
                    return;
                }
                const suggested = opt.getAttribute('data-leader-title');
                if (!suggested) {
                    return;
                }
                const leaderTitleField = form.querySelector('input[name="leader_title"]');
                const leaderLabelEl = form.querySelector('[data-mpz-leader-label]');
                if (leaderTitleField && leaderTitleField.getAttribute('data-dirty') !== '1') {
                    leaderTitleField.value = suggested;
                }
                if (leaderLabelEl) {
                    leaderLabelEl.textContent = suggested;
                }
            };

            const applyNameMeta = function (labelText, placeholderText) {
                if (nameLabel) {
                    nameLabel.textContent = '';
                    nameLabel.append(document.createTextNode((labelText || 'Nama Mitra') + ' '));
                    const req = document.createElement('span');
                    req.setAttribute('aria-hidden', 'true');
                    req.textContent = '*';
                    nameLabel.append(req);
                }
                if (nameInput && placeholderText) {
                    nameInput.setAttribute('placeholder', placeholderText);
                }
            };

            const syncFromCategorySelect = function () {
                const selectedOpt = categorySelect && categorySelect.selectedIndex >= 0
                    ? categorySelect.options[categorySelect.selectedIndex]
                    : null;
                const primaryGroup = selectedOpt ? (selectedOpt.getAttribute('data-primary-group') || '') : '';
                const nameLabelText = selectedOpt ? (selectedOpt.getAttribute('data-name-label') || 'Nama Mitra') : 'Nama Mitra';
                const namePh = selectedOpt ? (selectedOpt.getAttribute('data-name-placeholder') || 'Pilih kategori terlebih dahulu') : 'Pilih kategori terlebih dahulu';

                primaryRadios.forEach(function (radio) {
                    const isMatch = radio.value === primaryGroup;
                    radio.checked = isMatch;
                    const card = radio.closest('.mpz-cat-card');
                    if (card) {
                        card.classList.toggle('is-selected', isMatch);
                    }
                });

                const forcesExternal = primaryGroup === 'YAYASAN' || primaryGroup === 'KOMUNITAS';
                const prevForced = container.dataset.prevForcesExternal === '1';
                container.dataset.prevForcesExternal = forcesExternal ? '1' : '0';

                const affGrid = container.querySelector('[data-mitra-aff-grid]');
                const internalOpt = container.querySelector('[data-mitra-internal-option]');
                const externalOnlyNote = container.querySelector('[data-mitra-external-only-note]');
                const externalRadio = container.querySelector('input[name="affiliation_type"][value="EXTERNAL"]');
                const internalRadio = container.querySelector('input[name="affiliation_type"][value="INTERNAL"]');

                if (affGrid) {
                    affGrid.classList.toggle('grid-cols-1', forcesExternal);
                    affGrid.classList.toggle('grid-cols-2', !forcesExternal);
                }
                if (internalOpt) {
                    internalOpt.hidden = forcesExternal;
                }
                if (externalOnlyNote) {
                    externalOnlyNote.hidden = !forcesExternal;
                }
                if (internalRadio) {
                    internalRadio.disabled = forcesExternal;
                    internalRadio.required = !forcesExternal;
                }
                if (externalRadio) {
                    externalRadio.disabled = false;
                    externalRadio.required = true;
                }
                if (forcesExternal) {
                    if (internalRadio) {
                        internalRadio.checked = false;
                    }
                    if (externalRadio) {
                        externalRadio.checked = true;
                    }
                } else if (prevForced && internalRadio && externalRadio) {
                    externalRadio.checked = false;
                    internalRadio.checked = true;
                }
                syncAffiliation();

                applyNameMeta(nameLabelText, namePh);
                syncLeaderFromOption(selectedOpt);
                const entityGroup = selectedOpt ? (selectedOpt.getAttribute('data-entity-group') || '') : '';
                if (schoolAutofillWrap) {
                    schoolAutofillWrap.hidden = entityGroup !== 'PENDIDIKAN_AL_AZHAR';
                }
                if (selectedOpt && form) {
                    form.querySelectorAll('[data-meta-group]').forEach(function (el) {
                        const groups = (el.getAttribute('data-meta-group') || '').split(',');
                        el.classList.toggle('is-hidden', groups.indexOf(entityGroup) === -1 && entityGroup !== '');
                    });
                }
            };

            const syncAffiliation = function () {
                const checkedAff = container.querySelector('input[name="affiliation_type"]:checked');
                const isInternal = !checkedAff || checkedAff.value === 'INTERNAL';

                affRadios.forEach(function (radio) {
                    const card = radio.closest('.mpz-seg-radio');
                    if (card) {
                        card.classList.toggle('is-selected', radio.checked);
                    }
                });

                if (internalPanel) {
                    internalPanel.hidden = !isInternal;
                }

                let selectedChannelId = '';
                internalRadios.forEach(function (radio) {
                    radio.disabled = !isInternal;
                    radio.required = isInternal;
                    if (!isInternal) {
                        radio.checked = false;
                        radio.removeAttribute('aria-invalid');
                    } else if (radio.checked) {
                        selectedChannelId = radio.getAttribute('data-channel-id') || '';
                    }
                    const card = radio.closest('.mpz-seg-radio');
                    if (card) {
                        card.classList.toggle('is-selected', isInternal && radio.checked);
                    }
                });

                const hasMultiExt = externalChRadios.length > 1;
                if (externalPanel) {
                    externalPanel.hidden = isInternal || !hasMultiExt;
                }
                externalChRadios.forEach(function (radio) {
                    radio.disabled = isInternal || !hasMultiExt;
                    radio.required = !isInternal && hasMultiExt;
                    if (isInternal) {
                        radio.checked = false;
                    } else if (radio.checked) {
                        selectedChannelId = radio.value || '';
                    }
                    const card = radio.closest('.mpz-seg-radio');
                    if (card) {
                        card.classList.toggle('is-selected', !isInternal && radio.checked);
                    }
                });

                if (!isInternal && !hasMultiExt) {
                    selectedChannelId = singleExtChannelId;
                }
                if (channelHidden) {
                    channelHidden.value = selectedChannelId;
                }
            };

            primaryRadios.forEach(function (radio) {
                radio.addEventListener('change', function () {
                    if (!radio.checked) {
                        return;
                    }
                    const targetCatId = radio.getAttribute('data-default-category-id') || '';
                    if (categorySelect && targetCatId && targetCatId !== '0') {
                        categorySelect.value = targetCatId;
                        categorySelect.removeAttribute('aria-invalid');
                    }
                    syncFromCategorySelect();
                    if (categorySelect) {
                        categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
            });

            schoolRadios.forEach(function (radio) {
                radio.addEventListener('change', function () {
                    if (!radio.checked) {
                        return;
                    }
                    if (categorySelect && radio.value) {
                        categorySelect.value = radio.value;
                        categorySelect.removeAttribute('aria-invalid');
                        syncFromCategorySelect();
                        categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
            });

            if (schoolSelect) {
                schoolSelect.addEventListener('change', function () {
                    if (categorySelect && schoolSelect.value) {
                        categorySelect.value = schoolSelect.value;
                        categorySelect.removeAttribute('aria-invalid');
                        syncFromCategorySelect();
                        categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
            }

            if (categorySelect) {
                categorySelect.addEventListener('change', syncFromCategorySelect);
            }

            if (schoolPicker) {
                schoolPicker.addEventListener('change', function () {
                    const opt = schoolPicker.selectedIndex >= 0 ? schoolPicker.options[schoolPicker.selectedIndex] : null;
                    if (!opt || !opt.value) {
                        return;
                    }
                    const sName = opt.getAttribute('data-name') || '';
                    const sProv = opt.getAttribute('data-province') || '';
                    const sCity = opt.getAttribute('data-city') || '';
                    const sAddr = opt.getAttribute('data-address') || '';
                    const sPhone = opt.getAttribute('data-phone') || '';
                    const sEmail = opt.getAttribute('data-email') || '';

                    if (nameInput && sName) {
                        nameInput.value = sName;
                    }
                    const addrEl = container.querySelector('textarea[name="address"]');
                    if (addrEl && sAddr) {
                        addrEl.value = sAddr;
                    }
                    const phoneEl = container.querySelector('input[name="phone"]');
                    if (phoneEl && sPhone) {
                        phoneEl.value = sPhone;
                    }
                    const emailEl = container.querySelector('input[name="email"]');
                    if (emailEl && sEmail) {
                        emailEl.value = sEmail;
                    }
                    if (typeof container._hydrateWilayah === 'function' && (sProv || sCity)) {
                        container._hydrateWilayah({
                            province: sProv,
                            city: sCity,
                            district: '',
                            subdistrict: '',
                        });
                    }
                });
            }

            affRadios.forEach(function (radio) {
                radio.addEventListener('change', syncAffiliation);
            });
            internalRadios.forEach(function (radio) {
                radio.addEventListener('change', syncAffiliation);
            });
            externalChRadios.forEach(function (radio) {
                radio.addEventListener('change', syncAffiliation);
            });

            container._syncMitraState = function () {
                syncFromCategorySelect();
                syncAffiliation();
            };

            container._syncMitraState();

            const wilayahBase = container.getAttribute('data-wilayah-base') || '';
            const provEl = container.querySelector('[data-wilayah-role="province"]');
            const cityEl = container.querySelector('[data-wilayah-role="city"]');
            const distEl = container.querySelector('[data-wilayah-role="district"]');
            const villEl = container.querySelector('[data-wilayah-role="subdistrict"]');

            if (wilayahBase && provEl && cityEl && distEl && villEl) {
                const normalizeWilayah = function (raw) {
                    return String(raw || '')
                        .trim()
                        .toLowerCase()
                        .replace(/^(kota administrasi|kabupaten administrasi|kota adm\.|kab\. adm\.|kota|kabupaten|kab\.)\s+/, '')
                        .replace(/\s+/g, ' ')
                        .trim();
                };

                const fetchWilayah = function (url) {
                    if (!window.__mpzWilayahCache) {
                        window.__mpzWilayahCache = new Map();
                    }
                    if (window.__mpzWilayahCache.has(url)) {
                        return window.__mpzWilayahCache.get(url);
                    }
                    const promise = fetch(url, {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                    })
                        .then(function (res) {
                            if (!res.ok) {
                                throw new Error('HTTP ' + res.status);
                            }
                            return res.json();
                        })
                        .then(function (payload) {
                            return payload && Array.isArray(payload.items) ? payload.items : [];
                        })
                        .catch(function () {
                            window.__mpzWilayahCache.delete(url);
                            return [];
                        });
                    window.__mpzWilayahCache.set(url, promise);
                    return promise;
                };

                const updatePlaceholder = function (el, placeholder) {
                    el.setAttribute('data-placeholder', placeholder);
                    if (el.tomselect) {
                        el.tomselect.settings.placeholder = placeholder;
                        if (el.tomselect.control_input) {
                            el.tomselect.control_input.setAttribute('placeholder', placeholder);
                        }
                        if (typeof el.tomselect.inputState === 'function') {
                            el.tomselect.inputState();
                        }
                    }
                };

                const resolveProvinceValue = function (rawProv) {
                    const trimmed = String(rawProv || '').trim();
                    if (!trimmed) {
                        return '';
                    }
                    const lower = trimmed.toLowerCase();
                    if (lower === 'daerah khusus ibukota jakarta' || lower === 'd.k.i. jakarta' || lower === 'dkijakarta') {
                        return 'DKI Jakarta';
                    }
                    if (lower === 'daerah istimewa yogyakarta' || lower === 'd.i. yogyakarta' || lower === 'diy') {
                        return 'DI Yogyakarta';
                    }
                    const optMatch = Array.from(provEl.options).find(function (o) {
                        return o.value.toLowerCase() === lower;
                    });
                    return optMatch ? optMatch.value : trimmed;
                };

                const setProvValue = function (rawProv) {
                    const val = resolveProvinceValue(rawProv);
                    if (provEl.tomselect) {
                        if (val === '') {
                            provEl.tomselect.clear(true);
                        } else {
                            if (!provEl.tomselect.options[val]) {
                                provEl.tomselect.addOption({ value: val, text: val });
                            }
                            provEl.tomselect.setValue(val, true);
                        }
                    } else {
                        provEl.value = val;
                    }
                    return val;
                };

                const applySelectItems = function (el, items, selectedVal, opts) {
                    const cfg = opts || {};
                    const wanted = String(selectedVal || '').trim();
                    const wantedLower = wanted.toLowerCase();
                    const wantedNorm = normalizeWilayah(wanted);
                    let exactItem = null;
                    let normItem = null;

                    items.forEach(function (item) {
                        if (!item || !item.name) {
                            return;
                        }
                        if (!exactItem && item.name.toLowerCase() === wantedLower) {
                            exactItem = item;
                        }
                        if (!normItem && wantedNorm && normalizeWilayah(item.name) === wantedNorm) {
                            normItem = item;
                        }
                    });

                    const matched = exactItem || (cfg.matchNormalized ? normItem : null);
                    let valueToSelect = '';
                    if (wanted !== '') {
                        if (exactItem) {
                            valueToSelect = exactItem.name;
                        } else if (matched && !cfg.preserveCustom) {
                            valueToSelect = matched.name;
                        } else if (cfg.preserveCustom) {
                            valueToSelect = wanted;
                        }
                    }

                    if (el.tomselect) {
                        const ts = el.tomselect;
                        ts.clear(true);
                        ts.clearOptions();
                        ts.addOption({ value: '', text: '' });
                        items.forEach(function (item) {
                            ts.addOption({
                                value: item.name,
                                text: item.name,
                                code: item.code || '',
                                province: item.province || '',
                                showProvince: !!cfg.showProvince,
                            });
                        });
                        if (valueToSelect !== '' && !ts.options[valueToSelect]) {
                            ts.addOption({
                                value: valueToSelect,
                                text: valueToSelect,
                                code: matched ? (matched.code || '') : '',
                                province: matched ? (matched.province || '') : '',
                                showProvince: false,
                            });
                        }
                        if (cfg.placeholder) {
                            updatePlaceholder(el, cfg.placeholder);
                        }
                        if (valueToSelect !== '') {
                            ts.setValue(valueToSelect, true);
                        } else {
                            ts.clear(true);
                        }
                        if (typeof ts.refreshOptions === 'function') {
                            ts.refreshOptions(false);
                        }
                        if (cfg.disabled) {
                            ts.disable();
                        } else {
                            ts.enable();
                        }
                        if (typeof ts.inputState === 'function') {
                            ts.inputState();
                        }
                    } else {
                        el.options.length = 0;
                        el.add(new Option(cfg.placeholder || '', ''));
                        items.forEach(function (item) {
                            const opt = new Option(item.name, item.name);
                            opt.dataset.code = item.code || '';
                            opt.dataset.province = item.province || '';
                            el.add(opt);
                        });
                        if (valueToSelect !== '' && !Array.from(el.options).some(function (o) { return o.value === valueToSelect; })) {
                            const customOpt = new Option(valueToSelect, valueToSelect);
                            customOpt.dataset.code = matched ? (matched.code || '') : '';
                            customOpt.dataset.province = matched ? (matched.province || '') : '';
                            el.add(customOpt);
                        }
                        el.value = valueToSelect;
                        el.disabled = !!cfg.disabled;
                    }

                    return matched;
                };

                const getSelectedMeta = function (el) {
                    const val = el.value || '';
                    if (!val) {
                        return null;
                    }
                    if (el.tomselect && el.tomselect.options[val]) {
                        return el.tomselect.options[val];
                    }
                    const opt = el.selectedOptions ? el.selectedOptions[0] : null;
                    return opt ? { value: opt.value, text: opt.text, code: opt.dataset.code || '', province: opt.dataset.province || '' } : null;
                };

                let wilayahSeq = 0;
                let wilayahInternal = false;

                const withInternal = function (fn) {
                    wilayahInternal = true;
                    try {
                        fn();
                    } finally {
                        wilayahInternal = false;
                    }
                };

                container._hydrateWilayah = function (initial) {
                    const data = initial || {};
                    const mySeq = ++wilayahSeq;
                    const provVal = resolveProvinceValue(data.province || '');
                    const cityVal = String(data.city || '').trim();
                    const distVal = String(data.district || '').trim();
                    const villVal = String(data.subdistrict || '').trim();

                    withInternal(function () {
                        setProvValue(provVal);
                        applySelectItems(cityEl, [], cityVal, { disabled: true, placeholder: 'Memuat kota...', preserveCustom: cityVal !== '' });
                        applySelectItems(distEl, [], distVal, { disabled: true, placeholder: cityVal !== '' ? 'Memuat kecamatan...' : 'Pilih kota dahulu', preserveCustom: distVal !== '' });
                        applySelectItems(villEl, [], villVal, { disabled: true, placeholder: distVal !== '' ? 'Memuat kelurahan...' : 'Pilih kecamatan dahulu', preserveCustom: villVal !== '' });
                    });

                    const cityUrl = wilayahBase + '/kota' + (provVal ? '?province=' + encodeURIComponent(provVal) : '');
                    fetchWilayah(cityUrl).then(function (cityItems) {
                        if (mySeq !== wilayahSeq) {
                            return;
                        }
                        let matchedCity = null;
                        withInternal(function () {
                            matchedCity = applySelectItems(cityEl, cityItems, cityVal, {
                                disabled: false,
                                placeholder: 'Cari atau pilih kota',
                                showProvince: provVal === '',
                                matchNormalized: true,
                                preserveCustom: cityVal !== '',
                            });
                            if (!provVal && matchedCity && matchedCity.province) {
                                setProvValue(matchedCity.province);
                            }
                        });

                        if (!cityVal || !matchedCity || !matchedCity.code) {
                            withInternal(function () {
                                applySelectItems(distEl, [], distVal, {
                                    disabled: distVal === '',
                                    placeholder: 'Pilih kota dahulu',
                                    preserveCustom: distVal !== '',
                                });
                                applySelectItems(villEl, [], villVal, {
                                    disabled: villVal === '',
                                    placeholder: 'Pilih kecamatan dahulu',
                                    preserveCustom: villVal !== '',
                                });
                            });
                            return;
                        }

                        const distUrl = wilayahBase + '/kecamatan?regency_code=' + encodeURIComponent(matchedCity.code);
                        fetchWilayah(distUrl).then(function (distItems) {
                            if (mySeq !== wilayahSeq) {
                                return;
                            }
                            let matchedDist = null;
                            withInternal(function () {
                                matchedDist = applySelectItems(distEl, distItems, distVal, {
                                    disabled: false,
                                    placeholder: 'Cari atau pilih kecamatan',
                                    matchNormalized: true,
                                    preserveCustom: distVal !== '',
                                });
                            });

                            if (!distVal || !matchedDist || !matchedDist.code) {
                                withInternal(function () {
                                    applySelectItems(villEl, [], villVal, {
                                        disabled: villVal === '',
                                        placeholder: 'Pilih kecamatan dahulu',
                                        preserveCustom: villVal !== '',
                                    });
                                });
                                return;
                            }

                            const villUrl = wilayahBase + '/kelurahan?district_code=' + encodeURIComponent(matchedDist.code);
                            fetchWilayah(villUrl).then(function (villItems) {
                                if (mySeq !== wilayahSeq) {
                                    return;
                                }
                                withInternal(function () {
                                    applySelectItems(villEl, villItems, villVal, {
                                        disabled: false,
                                        placeholder: 'Cari atau pilih kelurahan',
                                        matchNormalized: true,
                                        preserveCustom: villVal !== '',
                                    });
                                });
                            });
                        });
                    });
                };

                provEl.addEventListener('change', function () {
                    if (wilayahInternal) {
                        return;
                    }
                    const mySeq = ++wilayahSeq;
                    const provVal = resolveProvinceValue(provEl.value || '');
                    withInternal(function () {
                        applySelectItems(cityEl, [], '', { disabled: true, placeholder: 'Memuat kota...' });
                        applySelectItems(distEl, [], '', { disabled: true, placeholder: 'Pilih kota dahulu' });
                        applySelectItems(villEl, [], '', { disabled: true, placeholder: 'Pilih kecamatan dahulu' });
                    });
                    const cityUrl = wilayahBase + '/kota' + (provVal ? '?province=' + encodeURIComponent(provVal) : '');
                    fetchWilayah(cityUrl).then(function (cityItems) {
                        if (mySeq !== wilayahSeq) {
                            return;
                        }
                        withInternal(function () {
                            applySelectItems(cityEl, cityItems, '', {
                                disabled: false,
                                placeholder: 'Cari atau pilih kota',
                                showProvince: provVal === '',
                            });
                        });
                    });
                });

                cityEl.addEventListener('change', function () {
                    if (wilayahInternal) {
                        return;
                    }
                    const mySeq = ++wilayahSeq;
                    const meta = getSelectedMeta(cityEl);
                    if (meta && meta.province && resolveProvinceValue(provEl.value || '') !== resolveProvinceValue(meta.province)) {
                        withInternal(function () {
                            setProvValue(meta.province);
                        });
                    }
                    withInternal(function () {
                        applySelectItems(distEl, [], '', { disabled: true, placeholder: meta && meta.code ? 'Memuat kecamatan...' : 'Pilih kota dahulu' });
                        applySelectItems(villEl, [], '', { disabled: true, placeholder: 'Pilih kecamatan dahulu' });
                    });
                    if (!meta || !meta.code) {
                        return;
                    }
                    const distUrl = wilayahBase + '/kecamatan?regency_code=' + encodeURIComponent(meta.code);
                    fetchWilayah(distUrl).then(function (distItems) {
                        if (mySeq !== wilayahSeq) {
                            return;
                        }
                        withInternal(function () {
                            applySelectItems(distEl, distItems, '', {
                                disabled: false,
                                placeholder: 'Cari atau pilih kecamatan',
                            });
                        });
                    });
                });

                distEl.addEventListener('change', function () {
                    if (wilayahInternal) {
                        return;
                    }
                    const mySeq = ++wilayahSeq;
                    const meta = getSelectedMeta(distEl);
                    withInternal(function () {
                        applySelectItems(villEl, [], '', { disabled: true, placeholder: meta && meta.code ? 'Memuat kelurahan...' : 'Pilih kecamatan dahulu' });
                    });
                    if (!meta || !meta.code) {
                        return;
                    }
                    const villUrl = wilayahBase + '/kelurahan?district_code=' + encodeURIComponent(meta.code);
                    fetchWilayah(villUrl).then(function (villItems) {
                        if (mySeq !== wilayahSeq) {
                            return;
                        }
                        withInternal(function () {
                            applySelectItems(villEl, villItems, '', {
                                disabled: false,
                                placeholder: 'Cari atau pilih kelurahan',
                            });
                        });
                    });
                });

                container._hydrateWilayah({
                    province: provEl.getAttribute('data-initial-value') || provEl.value || '',
                    city: cityEl.getAttribute('data-initial-value') || cityEl.value || '',
                    district: distEl.getAttribute('data-initial-value') || distEl.value || '',
                    subdistrict: villEl.getAttribute('data-initial-value') || villEl.value || '',
                });
            }
        });

        scope.querySelectorAll('[data-mpz-tabs="1"]').forEach(function (tabRoot) {
            if (tabRoot.dataset.tabsBound) {
                return;
            }
            tabRoot.dataset.tabsBound = '1';

            const buttons = Array.from(tabRoot.querySelectorAll('[role="tab"][data-tab-target]'));
            const panels = Array.from(tabRoot.querySelectorAll('[role="tabpanel"][data-tab-panel]'));
            if (buttons.length === 0) {
                return;
            }

            const resolveHashTab = function (hash) {
                const clean = (hash || '').toLowerCase();
                if (clean === '#rekening-pengembalian' || clean === '#tab-rekening') {
                    return 'rekening';
                }
                if (clean === '#mpz-pic-access-heading' || clean === '#tab-pic') {
                    return 'pic';
                }
                if (clean === '#tab-riwayat') {
                    return 'riwayat';
                }
                if (clean === '#tab-profil') {
                    return 'profil';
                }
                return '';
            };

            const activateTab = function (targetKey, focusBtn) {
                const matched = buttons.find(function (btn) {
                    return btn.getAttribute('data-tab-target') === targetKey;
                });
                const resolvedKey = matched ? targetKey : buttons[0].getAttribute('data-tab-target');

                buttons.forEach(function (btn) {
                    const isActive = btn.getAttribute('data-tab-target') === resolvedKey;
                    btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
                    btn.setAttribute('tabindex', isActive ? '0' : '-1');
                    if (isActive && focusBtn) {
                        btn.focus();
                    }
                });

                panels.forEach(function (panel) {
                    panel.hidden = panel.getAttribute('data-tab-panel') !== resolvedKey;
                });
            };

            buttons.forEach(function (btn, idx) {
                btn.addEventListener('click', function () {
                    activateTab(btn.getAttribute('data-tab-target'), false);
                });

                btn.addEventListener('keydown', function (event) {
                    let nextIdx = -1;
                    if (event.key === 'ArrowRight') {
                        nextIdx = (idx + 1) % buttons.length;
                    } else if (event.key === 'ArrowLeft') {
                        nextIdx = (idx - 1 + buttons.length) % buttons.length;
                    } else if (event.key === 'Home') {
                        nextIdx = 0;
                    } else if (event.key === 'End') {
                        nextIdx = buttons.length - 1;
                    }
                    if (nextIdx >= 0) {
                        event.preventDefault();
                        activateTab(buttons[nextIdx].getAttribute('data-tab-target'), true);
                    }
                });
            });

            const hashTab = resolveHashTab(window.location.hash);
            const initial = hashTab || tabRoot.getAttribute('data-initial-tab') || 'profil';
            activateTab(initial, false);

            window.addEventListener('hashchange', function () {
                if (!document.body.contains(tabRoot)) {
                    return;
                }
                const nextFromHash = resolveHashTab(window.location.hash);
                if (nextFromHash) {
                    activateTab(nextFromHash, false);
                }
            });
        });

        const swalToastHost = scope.querySelector('#toast-stack[data-swal-toast]');
        if (swalToastHost && !swalToastHost.dataset.swalShown && window.Swal && typeof window.Swal.mixin === 'function') {
            swalToastHost.dataset.swalShown = '1';
            const icon = swalToastHost.getAttribute('data-swal-toast') || 'success';
            const message = swalToastHost.getAttribute('data-swal-message') || '';
            if (message !== '') {
                swalToastHost.style.display = 'none';
                window.Swal.mixin({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 4200,
                    timerProgressBar: true,
                    didOpen: function (toast) {
                        toast.addEventListener('mouseenter', window.Swal.stopTimer);
                        toast.addEventListener('mouseleave', window.Swal.resumeTimer);
                    },
                }).fire({
                    icon: icon,
                    title: message,
                });
            }
        }

        scope.querySelectorAll('[data-mpz-quick-category]').forEach(function (selectEl) {
            if (selectEl.dataset.quickCatBound) {
                return;
            }
            selectEl.dataset.quickCatBound = '1';
            const form = selectEl.closest('form');
            const syncQuickLeader = function () {
                if (!form) {
                    return;
                }
                const opt = selectEl.options[selectEl.selectedIndex];
                const suggested = opt ? opt.getAttribute('data-leader-title') : '';
                if (!suggested) {
                    return;
                }
                const hiddenTitle = form.querySelector('input[name="leader_title"]');
                const labelEl = form.querySelector('[data-mpz-leader-label]');
                if (hiddenTitle) {
                    hiddenTitle.value = suggested;
                }
                if (labelEl) {
                    labelEl.textContent = suggested;
                }
            };
            selectEl.addEventListener('change', syncQuickLeader);
            if (selectEl.value !== '') {
                syncQuickLeader();
            }
        });

        scope.querySelectorAll('dialog[data-region-form-reopen], dialog[data-dialog-reopen]').forEach(function (dialog) {
            dialog.removeAttribute('data-region-form-reopen');
            dialog.removeAttribute('data-dialog-reopen');
            const triggers = document.querySelectorAll('[data-dialog-open="' + dialog.id + '"]');
            const trigger = Array.from(triggers).find(function (button) {
                return button.getClientRects().length > 0;
            });
            openDialog(dialog, trigger);
        });

        const loginForm = scope.querySelector('#loginForm');
        const loginIdentifier = scope.querySelector('#identifier');
        const loginPassword = scope.querySelector('#password');
        const rememberCheck = scope.querySelector('#remember_identifier');
        if (loginForm && loginIdentifier && !loginForm.dataset.rememberBound) {
            loginForm.dataset.rememberBound = '1';
            const flashWrap = loginForm.closest('.login-navy-body')?.querySelector('.login-flash-wrap') || null;
            const showLoginError = function (message) {
                if (!flashWrap) {
                    return;
                }
                flashWrap.querySelectorAll('.alert-error').forEach(function (el) {
                    el.remove();
                });
                const alertEl = document.createElement('div');
                alertEl.className = 'alert alert-error';
                alertEl.setAttribute('role', 'alert');
                alertEl.setAttribute('data-login-client-error', '1');
                const iconEl = document.createElement('span');
                iconEl.className = 'ms-icon';
                iconEl.setAttribute('aria-hidden', 'true');
                iconEl.textContent = 'error';
                const bodyEl = document.createElement('div');
                bodyEl.className = 'alert-body';
                bodyEl.textContent = message;
                alertEl.appendChild(iconEl);
                alertEl.appendChild(bodyEl);
                flashWrap.prepend(alertEl);
            };
            const clearLoginClientError = function () {
                loginIdentifier.removeAttribute('aria-invalid');
                if (loginPassword) {
                    loginPassword.removeAttribute('aria-invalid');
                }
                if (flashWrap) {
                    flashWrap.querySelectorAll('[data-login-client-error]').forEach(function (el) {
                        el.remove();
                    });
                }
            };

            // Keep saved emails from the previous login form.
            const REMEMBER_KEY = 'mpz_remembered_email';
            if (rememberCheck) {
                try {
                    const savedIdentifier = localStorage.getItem(REMEMBER_KEY);
                    if (savedIdentifier && loginIdentifier.value.trim() === '') {
                        loginIdentifier.value = savedIdentifier;
                        rememberCheck.checked = true;
                    }
                } catch (e) {}
            }

            if (flashWrap && flashWrap.querySelector('.alert-error') && loginPassword) {
                loginPassword.value = '';
                if (loginIdentifier.value.trim() !== '') {
                    loginPassword.setAttribute('aria-invalid', 'true');
                    loginPassword.focus();
                } else {
                    loginIdentifier.setAttribute('aria-invalid', 'true');
                    loginIdentifier.focus();
                }
            }

            loginIdentifier.addEventListener('input', clearLoginClientError);
            if (loginPassword) {
                loginPassword.addEventListener('input', clearLoginClientError);
            }

            loginForm.addEventListener('submit', function (event) {
                clearLoginClientError();
                const idVal = loginIdentifier.value.trim();
                const pwVal = loginPassword ? loginPassword.value : '';

                if (idVal === '') {
                    event.preventDefault();
                    loginIdentifier.setAttribute('aria-invalid', 'true');
                    showLoginError(pwVal.trim() === ''
                        ? 'Masukkan username atau email dan kata sandi Anda.'
                        : 'Masukkan username atau email Anda.');
                    loginIdentifier.focus();
                    return;
                }

                if (loginPassword && pwVal.trim() === '') {
                    event.preventDefault();
                    loginPassword.value = '';
                    loginPassword.setAttribute('aria-invalid', 'true');
                    showLoginError('Masukkan kata sandi Anda.');
                    loginPassword.focus();
                    return;
                }

                if (rememberCheck) {
                    try {
                        if (rememberCheck.checked && idVal !== '') {
                            localStorage.setItem(REMEMBER_KEY, idVal);
                        } else {
                            localStorage.removeItem(REMEMBER_KEY);
                        }
                    } catch (e) {}
                }
            });
        }

        scope.querySelectorAll('[data-auto-dismiss]').forEach(function (toast) {
            if (toast.dataset.dismissBound) {
                return;
            }
            toast.dataset.dismissBound = '1';
            let timer = null;
            const closeToast = function () {
                toast.classList.add('is-closing');
                setTimeout(function () {
                    toast.remove();
                }, 160);
            };
            const startTimer = function () {
                timer = setTimeout(closeToast, 4500);
            };
            const stopTimer = function () {
                if (timer) {
                    clearTimeout(timer);
                    timer = null;
                }
            };
            toast.addEventListener('mouseenter', stopTimer);
            toast.addEventListener('focusin', stopTimer);
            toast.addEventListener('mouseleave', startTimer);
            toast.addEventListener('focusout', startTimer);
            startTimer();
        });

        const applyUnitPrefillToAddUser = function (dialog, unitMeta, force) {
            if (!dialog || !unitMeta) {
                return;
            }
            const fillField = function (id, nextVal) {
                const el = dialog.querySelector('#' + id);
                if (!el) {
                    return;
                }
                const current = (el.value || '').trim();
                const autoPrev = el.dataset.autoFillVal || '';
                if (force || current === '' || current === autoPrev) {
                    el.value = nextVal || '';
                    el.dataset.autoFillVal = nextVal || '';
                }
            };
            fillField('add_usr_name', unitMeta.picName);
            fillField('add_usr_email', unitMeta.email);
        };

        const addUserDialog = scope.querySelector('#add-user-dialog');
        const addUserUnitSelect = addUserDialog ? addUserDialog.querySelector('#add_usr_unit') : null;
        if (addUserUnitSelect && !addUserUnitSelect.dataset.userPrefillBound) {
            addUserUnitSelect.dataset.userPrefillBound = '1';
            const getFirstSelectedMeta = function () {
                const firstVal = addUserUnitSelect.tomselect
                    ? (addUserUnitSelect.tomselect.items[0] || '')
                    : (addUserUnitSelect.selectedOptions && addUserUnitSelect.selectedOptions[0] ? addUserUnitSelect.selectedOptions[0].value : '');
                if (!firstVal) {
                    return null;
                }
                if (addUserUnitSelect.tomselect && addUserUnitSelect.tomselect.options[firstVal]) {
                    const optData = addUserUnitSelect.tomselect.options[firstVal];
                    return {
                        picName: optData.picName || '',
                        email: optData.email || '',
                    };
                }
                const opt = Array.from(addUserUnitSelect.options).find(function (o) {
                    return o.value === firstVal;
                });
                return opt ? {
                    picName: opt.getAttribute('data-pic-name') || '',
                    email: opt.getAttribute('data-email') || '',
                } : null;
            };
            const onUnitChange = function () {
                const meta = getFirstSelectedMeta();
                if (meta) {
                    applyUnitPrefillToAddUser(addUserDialog, meta, false);
                }
            };
            addUserUnitSelect.addEventListener('change', onUnitChange);
        }

        if (addUserDialog && addUserDialog.hasAttribute('data-auto-open-unit')) {
            const autoUnitId = addUserDialog.getAttribute('data-auto-open-unit') || '';
            addUserDialog.removeAttribute('data-auto-open-unit');
            if (addUserUnitSelect && autoUnitId !== '') {
                if (addUserUnitSelect.tomselect) {
                    addUserUnitSelect.tomselect.clear(true);
                    addUserUnitSelect.tomselect.setValue([autoUnitId], true);
                } else {
                    Array.from(addUserUnitSelect.options).forEach(function (o) {
                        o.selected = o.value === autoUnitId;
                    });
                }
                const matchedOpt = Array.from(addUserUnitSelect.options).find(function (o) {
                    return o.value === autoUnitId;
                });
                if (matchedOpt) {
                    applyUnitPrefillToAddUser(addUserDialog, {
                        picName: matchedOpt.getAttribute('data-pic-name') || '',
                        email: matchedOpt.getAttribute('data-email') || '',
                    }, true);
                }
            }
            const sendCb = addUserDialog.querySelector('#add_usr_send_email');
            if (sendCb) {
                sendCb.checked = false;
            }
            openDialog(addUserDialog, null);
            const nameEl = addUserDialog.querySelector('#add_usr_name');
            const emailEl = addUserDialog.querySelector('#add_usr_email');
            const focusTarget = (nameEl && nameEl.value.trim() !== '' && emailEl && emailEl.value.trim() !== '')
                ? addUserDialog.querySelector('#add_usr_password')
                : nameEl;
            if (focusTarget) {
                focusTarget.focus();
            }
        }

        initMpzMaps(scope);

        const metaToken = getMetaCsrf();
        if (metaToken) {
            scope.querySelectorAll('input[name="' + CSRF_INPUT_NAME + '"]').forEach(function (input) {
                input.value = metaToken;
            });
        }
    }

    function escapeMapHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function safeMapUrl(url) {
        const str = String(url || '').trim();
        if (/^(https?:\/\/|\/)/i.test(str)) {
            return str;
        }
        return '#';
    }

    function initMpzMaps(scope) {
        if (!window.L) {
            return;
        }
        const pinColors = {
            YAYASAN: '#7c3aed',
            SEKOLAH: '#2563eb',
            KOMUNITAS: '#0d9488',
            MASJID: '#15803d',
        };
        (scope || document).querySelectorAll('[data-mpz-map]').forEach(function (mapEl) {
            if (mapEl._mpzLeafletMap) {
                mapEl._mpzLeafletMap.invalidateSize();
                return;
            }
            const dataEl = document.getElementById('mpz-map-data');
            let markers = [];
            if (dataEl && dataEl.textContent) {
                try {
                    const parsed = JSON.parse(dataEl.textContent);
                    if (Array.isArray(parsed)) {
                        markers = parsed;
                    }
                } catch (e) {
                    markers = [];
                }
            }

            const map = window.L.map(mapEl, {
                scrollWheelZoom: true,
                zoomControl: true,
            }).setView([-2.5, 118.0], 5);

            window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                referrerPolicy: 'strict-origin-when-cross-origin',
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(map);

            const byId = new Map();
            const boundsPoints = [];
            let highlightLayer = null;

            const geoEl = document.getElementById('mpz-map-province-geo');
            if (geoEl && geoEl.textContent) {
                try {
                    const provinceFeature = JSON.parse(geoEl.textContent);
                    if (provinceFeature && provinceFeature.geometry) {
                        highlightLayer = window.L.geoJSON(provinceFeature, {
                            interactive: false,
                            style: {
                                color: '#ca8a04',
                                weight: 2.5,
                                opacity: 0.95,
                                fillColor: '#facc15',
                                fillOpacity: 0.30,
                                lineJoin: 'round',
                            },
                        }).addTo(map);
                    }
                } catch (e) {
                    highlightLayer = null;
                }
            }

            markers.forEach(function (m) {
                if (typeof m.lat !== 'number' || typeof m.lng !== 'number') {
                    return;
                }
                const pinColor = m.pin_color || (m.is_active ? (pinColors[m.group] || '#2563eb') : '#64748b');
                const badgeColor = m.badge_color || pinColor;
                const glyph = escapeMapHtml(m.glyph || '•');
                const glyphColor = m.glyph_color || badgeColor;
                const innerRingStroke = m.is_external ? '#ea580c' : 'none';
                const innerRingWidth = m.is_external ? '1.8' : '0';
                const pinHtml = '<svg class="mpz-pin-svg" width="32" height="40" viewBox="0 0 32 40" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
                    + '<path d="M16 1C7.72 1 1 7.72 1 16c0 10.1 12.95 21.85 13.98 22.76a1.5 1.5 0 0 0 2.04 0C18.05 37.85 31 26.1 31 16 31 7.72 24.28 1 16 1Z" fill="' + pinColor + '" stroke="#ffffff" stroke-width="2"/>'
                    + '<circle cx="16" cy="15.5" r="8.2" fill="#ffffff" stroke="' + innerRingStroke + '" stroke-width="' + innerRingWidth + '"/>'
                    + '<text x="16" y="19.3" text-anchor="middle" font-family="Plus Jakarta Sans, system-ui, sans-serif" font-size="10.5" font-weight="800" fill="' + glyphColor + '">' + glyph + '</text>'
                    + '</svg>';
                const icon = window.L.divIcon({
                    className: 'mpz-pin-icon',
                    html: pinHtml,
                    iconSize: [32, 40],
                    iconAnchor: [16, 39],
                    popupAnchor: [0, -35],
                });

                const locationLine = m.location || m.address || '';
                const precisionNote = m.precision === 'city'
                    ? 'Titik pusat Kota/Kabupaten'
                    : (m.precision === 'province' ? 'Titik pusat Provinsi' : '');
                const affBadge = m.affiliation && m.affiliation !== 'Belum ditentukan'
                    ? '<span class="mpz-map-popup-aff' + (m.is_external ? ' is-external' : '') + '">' + escapeMapHtml(m.affiliation) + '</span>'
                    : '';
                const statusBadge = !m.is_active
                    ? '<span class="mpz-map-popup-status">Nonaktif</span>'
                    : '';
                const contactParts = [];
                if (m.pic_name) {
                    contactParts.push(escapeMapHtml(m.pic_name));
                }
                if (m.phone) {
                    contactParts.push(escapeMapHtml(m.phone));
                }

                const popupHtml = '<div class="mpz-map-popup">'
                    + '<div class="mpz-map-popup-head">'
                    + '<span class="mpz-map-popup-badge" style="background-color:' + badgeColor + '">' + escapeMapHtml(m.category) + '</span>'
                    + affBadge
                    + statusBadge
                    + '</div>'
                    + '<p class="mpz-map-popup-title">' + escapeMapHtml(m.name) + '</p>'
                    + (locationLine ? '<p class="mpz-map-popup-meta">' + escapeMapHtml(locationLine) + '</p>' : '')
                    + (contactParts.length > 0 ? '<p class="mpz-map-popup-meta">PIC: ' + contactParts.join(' · ') + '</p>' : '')
                    + (precisionNote ? '<p class="mpz-map-popup-note">' + escapeMapHtml(precisionNote) + '</p>' : '')
                    + '<a class="mpz-map-popup-link" href="' + escapeMapHtml(safeMapUrl(m.detail_url)) + '">Lihat Detail &rarr;</a>'
                    + '</div>';

                const marker = window.L.marker([m.lat, m.lng], {
                    icon: icon,
                    title: String(m.name || ''),
                }).addTo(map);
                marker.bindPopup(popupHtml, {
                    maxWidth: window.innerWidth < 640 ? 225 : 265,
                    autoPanPaddingTopLeft: [16, 60],
                    autoPanPaddingBottomRight: [16, 16],
                });
                byId.set(String(m.id), marker);
                boundsPoints.push([m.lat, m.lng]);
            });

            const fitAll = function () {
                if (highlightLayer && highlightLayer.getBounds && highlightLayer.getBounds().isValid()) {
                    map.fitBounds(highlightLayer.getBounds(), { padding: [72, 72], maxZoom: 9 });
                } else if (boundsPoints.length === 1) {
                    map.setView(boundsPoints[0], 7);
                } else if (boundsPoints.length > 1) {
                    map.fitBounds(boundsPoints, { padding: [72, 72], maxZoom: 8 });
                } else {
                    map.setView([-2.5, 118.0], 5);
                }
            };
            fitAll();

            const fitBtn = document.getElementById('mpz-map-fit-btn');
            if (fitBtn && !fitBtn.dataset.mapBound) {
                fitBtn.dataset.mapBound = '1';
                fitBtn.addEventListener('click', function () {
                    map.closePopup();
                    fitAll();
                });
            }

            (scope || document).querySelectorAll('[data-map-focus-id]').forEach(function (btn) {
                if (btn.dataset.mapBound) {
                    return;
                }
                btn.dataset.mapBound = '1';
                btn.addEventListener('click', function () {
                    const id = btn.getAttribute('data-map-focus-id') || '';
                    const marker = byId.get(id);
                    if (!marker) {
                        return;
                    }
                    const ll = marker.getLatLng();
                    map.flyTo(ll, Math.max(map.getZoom(), 12), { duration: 0.45 });
                    map.once('moveend', function () {
                        marker.openPopup();
                    });
                    if (window.innerWidth < 1024) {
                        mapEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                });
            });

            mapEl._mpzLeafletMap = map;
            if (typeof window.ResizeObserver === 'function') {
                const ro = new window.ResizeObserver(function () {
                    if (mapEl._mpzLeafletMap) {
                        mapEl._mpzLeafletMap.invalidateSize();
                    }
                });
                ro.observe(mapEl);
                mapEl._mpzResizeObserver = ro;
            }
            window.requestAnimationFrame(function () {
                if (mapEl._mpzLeafletMap) {
                    mapEl._mpzLeafletMap.invalidateSize();
                }
            });
        });
    }

    function showErrorToast(message) {
        let stack = document.getElementById('toast-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'toast-stack';
            stack.className = 'toast-stack';
            document.body.appendChild(stack);
        }
        const item = document.createElement('div');
        item.className = 'toast-item toast-error';
        item.setAttribute('role', 'alert');

        const content = document.createElement('div');
        content.className = 'toast-content';

        const icon = document.createElement('span');
        icon.className = 'ms-icon ms-icon-sm';
        icon.setAttribute('aria-hidden', 'true');
        icon.textContent = 'error';

        const text = document.createElement('span');
        text.textContent = message;

        content.appendChild(icon);
        content.appendChild(text);

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'toast-dismiss';
        btn.setAttribute('data-toast-close', '1');
        btn.textContent = 'Tutup';

        item.appendChild(content);
        item.appendChild(btn);
        stack.appendChild(item);
    }

    function prepareRegionUnitPicker(panel) {
        const category = panel.querySelector('[data-region-unit-category]');
        const catalog = document.getElementById('region-unit-catalog').content;
        const unit = panel.querySelector('[data-region-unit-select]');
        const add = panel.querySelector('[data-region-unit-add]');
        const list = panel.querySelector('[data-region-unit-list]');
        const noChoices = panel.querySelector('[data-region-unit-empty]');
        const noMembers = panel.querySelector('[data-region-unit-list-empty]');
        const selected = new Set();
        const findUnit = (id) => catalog.getElementById('region-unit-option-' + id);

        function appendUnit(option) {
            selected.add(option.value);
            const row = document.createElement('li');
            const label = document.createElement('div');
            label.className = 'region-unit-picker-label';
            label.textContent = option.text;
            if (option.dataset.currentRegionId !== '0' && option.dataset.currentRegionId !== panel.dataset.regionId) {
                const origin = document.createElement('span');
                origin.className = 'rm-unit-origin';
                origin.textContent = 'Saat ini: ' + option.dataset.currentRegionLabel + '. Unit akan dipindahkan saat disimpan.';
                label.appendChild(origin);
            }

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-secondary btn-sm';
            remove.dataset.regionUnitRemove = option.value;
            remove.setAttribute('aria-label', 'Lepas ' + option.text);
            remove.textContent = 'Lepas';

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'unit_ids[]';
            input.value = option.value;
            row.append(label, remove, input);
            list.appendChild(row);
        }

        function syncChoices() {
            unit.options.length = 1;
            unit.value = '';
            const group = catalog.getElementById('region-unit-category-' + category.value);
            if (group) {
                for (const option of group.children) {
                    if (!selected.has(option.value)) {
                        unit.add(new Option(option.text, option.value));
                    }
                }
            }
            unit.disabled = unit.options.length === 1;
            add.disabled = true;
            noChoices.hidden = !group || !unit.disabled;
            if (!noChoices.hidden) {
                noChoices.textContent = group.childElementCount === 0
                    ? 'Belum ada MPZ pada kategori ini. Tambahkan melalui Data MPZ.'
                    : 'Semua MPZ pada kategori ini sudah dipilih.';
            }
        }

        list.replaceChildren();
        for (const id of panel.dataset.initialUnitIds.split(',')) {
            const option = findUnit(id);
            if (option && !selected.has(id)) {
                appendUnit(option);
            }
        }
        noMembers.hidden = selected.size > 0;
        syncChoices();

        panel.onchange = function (event) {
            if (event.target === category) {
                syncChoices();
            } else if (event.target === unit) {
                add.disabled = unit.value === '';
            }
        };
        panel.onclick = function (event) {
            const remove = event.target.closest('[data-region-unit-remove]');
            if (remove) {
                const id = remove.dataset.regionUnitRemove;
                selected.delete(id);
                remove.closest('li').remove();
                announceStatus(findUnit(id).text + ' dilepas dari daftar.');
            } else if (event.target === add) {
                const option = findUnit(unit.value);
                if (!option || selected.has(option.value)) {
                    return;
                }
                appendUnit(option);
                announceStatus(option.text + ' ditambahkan ke daftar.');
            } else {
                return;
            }

            noMembers.hidden = selected.size > 0;
            syncChoices();
            (unit.disabled ? category : unit).focus();
        };
    }

    function prepareRegionDialog(dialog) {
        const form = dialog.querySelector('[data-region-form]');
        if (!form) {
            return;
        }
        form.reset();
        form.querySelector('.region-dialog-options').open = false;
        form.querySelectorAll('[data-touched], [aria-invalid]').forEach(function (field) {
            field.removeAttribute('data-touched');
            field.removeAttribute('aria-invalid');
        });

        const name = form.querySelector('[data-region-name]');
        const customName = form.querySelector('[data-region-custom-name]');
        const customField = form.querySelector('[data-region-custom-field]');
        function syncName() {
            const isCustom = name.selectedOptions[0].hasAttribute('data-region-custom-option');
            name.name = isCustom ? '' : 'name';
            customField.hidden = !isCustom;
            customName.disabled = !isCustom;
            customName.required = isCustom;
        }
        name.onchange = syncName;
        syncName();

        prepareRegionUnitPicker(form.querySelector('[data-region-unit-picker]'));
    }

    function openDialog(dialog, trigger) {
        if (!dialog || dialog.open || typeof dialog.showModal !== 'function') {
            return;
        }
        prepareRegionDialog(dialog);
        lastDialogTrigger = trigger;
        dialog.showModal();
        const firstInput = dialog.querySelector('input:not([type="hidden"]), select, textarea, button:not([data-dialog-close])');
        if (firstInput) {
            firstInput.focus();
        }
    }

    function closeDialog(dialog) {
        if (dialog && dialog.open) {
            dialog.close();
        }
    }

    document.body.addEventListener('mpz-option-created', function (event) {
        const {field, value, label, entityGroup, groupLabel, leaderTitle} = event.detail;
        const select = document.getElementById(field)
            || document.querySelector('dialog[open] select[data-add-dialog][name="' + CSS.escape(field) + '"]')
            || document.querySelector('select[data-add-dialog][name="' + CSS.escape(field) + '"]');
        const addOption = select?.querySelector('[data-add-option]');
        if (!addOption) {
            return;
        }
        const option = new Option(label, value);
        if (entityGroup && leaderTitle) {
            option.dataset.entityGroup = entityGroup;
            option.dataset.leaderTitle = leaderTitle;
            let group = select.querySelector(`optgroup[data-entity-group="${CSS.escape(entityGroup)}"]`);
            if (!group) {
                group = document.createElement('optgroup');
                group.dataset.entityGroup = entityGroup;
                group.label = groupLabel;
                addOption.before(group);
            }
            group.append(option);
        } else {
            addOption.before(option);
        }
        select.value = value;
        select.dispatchEvent(new Event('change', {bubbles: true}));

        const dialog = document.getElementById(select.dataset.addDialog);
        dialog.querySelector('form').reset();
        dialog.querySelector('[role="alert"]').textContent = '';
        closeDialog(dialog);
        announceStatus(label + ' ditambahkan.');
    });

    document.addEventListener('click', function (event) {
        const collapseBtn = event.target.closest('#sidebarCollapseBtn');
        if (collapseBtn) {
            toggleSidebarCollapse();
            return;
        }

        const toggleBtn = event.target.closest('#sidebarToggleBtn');
        if (toggleBtn) {
            const els = getSidebarEls();
            const isOpen = els.sidebar && els.sidebar.classList.contains('is-open');
            setSidebarOpen(!isOpen, true);
            return;
        }

        if (event.target.closest('#sidebarCloseBtn') || event.target.closest('#sidebarBackdrop')) {
            setSidebarOpen(false, true);
            return;
        }

        const clearBtn = event.target.closest('[data-search-clear]');
        if (clearBtn) {
            const wrap = clearBtn.closest('.search-inline');
            const input = wrap ? wrap.querySelector('input[type="search"]') : null;
            if (input) {
                input.value = '';
                clearBtn.classList.add('is-hidden');
                input.focus();
                submitFilterForm(input.closest('form'));
            }
            return;
        }

        const genBtn = event.target.closest('[data-generate-password]');
        if (genBtn) {
            const ids = (genBtn.getAttribute('data-generate-password') || '').split(/\s+/).filter(Boolean);
            const targets = ids.map(function (id) {
                return document.getElementById(id);
            }).filter(function (input) {
                return input && !input.disabled;
            });
            if (targets.length > 0) {
                const value = generateRandomPassword(16);
                targets.forEach(function (input) {
                    input.value = value;
                    input.type = 'text';
                    input.removeAttribute('aria-invalid');
                    input.dispatchEvent(new Event('input', {bubbles: true}));
                    const toggle = input.closest('.relative')?.querySelector('[data-toggle-password]');
                    if (toggle) {
                        toggle.setAttribute('aria-pressed', 'true');
                        toggle.setAttribute('aria-label', 'Sembunyikan kata sandi');
                        const icon = toggle.querySelector('.ms-icon');
                        if (icon) {
                            icon.textContent = 'visibility_off';
                        }
                    }
                });
                targets[0].focus();
                targets[0].select();
                announceStatus('Kata sandi acak dibuat.');
            }
            return;
        }

        const pwToggle = event.target.closest('[data-toggle-password]');
        if (pwToggle) {
            const targetId = pwToggle.getAttribute('data-toggle-password');
            const input = targetId ? document.getElementById(targetId) : null;
            if (input) {
                const reveal = input.type === 'password';
                input.type = reveal ? 'text' : 'password';
                pwToggle.setAttribute('aria-pressed', reveal ? 'true' : 'false');
                pwToggle.setAttribute('aria-label', reveal ? 'Sembunyikan kata sandi' : 'Lihat kata sandi');
                const icon = pwToggle.querySelector('.ms-icon');
                if (icon) {
                    icon.textContent = reveal ? 'visibility_off' : 'visibility';
                }
            }
            return;
        }

        const userAddUnitTrigger = event.target.closest('[data-user-add-unit]');
        if (userAddUnitTrigger) {
            const dialog = document.getElementById('add-user-dialog');
            if (dialog) {
                const unitId = userAddUnitTrigger.getAttribute('data-unit-id') || '';
                const unitSel = dialog.querySelector('#add_usr_unit');
                if (unitSel && unitId !== '') {
                    if (unitSel.tomselect) {
                        unitSel.tomselect.clear(true);
                        unitSel.tomselect.setValue([unitId], true);
                        unitSel.tomselect.control.classList.remove('is-invalid');
                    } else {
                        Array.from(unitSel.options).forEach(function (o) {
                            o.selected = o.value === unitId;
                        });
                    }
                }
                const unitErr = dialog.querySelector('[data-unit-error]');
                if (unitErr) {
                    unitErr.textContent = '';
                    unitErr.classList.add('hidden');
                }
                const setVal = function (id, val) {
                    const el = dialog.querySelector('#' + id);
                    if (el) {
                        el.value = val || '';
                        el.dataset.autoFillVal = val || '';
                    }
                };
                setVal('add_usr_name', userAddUnitTrigger.getAttribute('data-pic-name'));
                setVal('add_usr_email', userAddUnitTrigger.getAttribute('data-email'));
                setVal('add_usr_username', '');
                setVal('add_usr_password', '');
                const pwEl = dialog.querySelector('#add_usr_password');
                if (pwEl) {
                    pwEl.type = 'password';
                }
                const pwToggle = dialog.querySelector('[data-toggle-password="add_usr_password"]');
                if (pwToggle) {
                    pwToggle.setAttribute('aria-pressed', 'false');
                    pwToggle.setAttribute('aria-label', 'Lihat password');
                    const icon = pwToggle.querySelector('.ms-icon');
                    if (icon) {
                        icon.textContent = 'visibility';
                    }
                }
                const sendCb = dialog.querySelector('#add_usr_send_email');
                if (sendCb) {
                    sendCb.checked = false;
                }
                openDialog(dialog, userAddUnitTrigger);
                const nameEl = dialog.querySelector('#add_usr_name');
                const emailEl = dialog.querySelector('#add_usr_email');
                const focusTarget = (nameEl && nameEl.value.trim() !== '' && emailEl && emailEl.value.trim() !== '')
                    ? dialog.querySelector('#add_usr_password')
                    : nameEl;
                if (focusTarget) {
                    focusTarget.focus();
                }
            }
            return;
        }

        const schDetailTrigger = event.target.closest('[data-school-detail-open]');
        if (schDetailTrigger) {
            const dialog = document.getElementById('school-detail-dialog');
            if (dialog) {
                let d = {};
                try {
                    d = JSON.parse(schDetailTrigger.getAttribute('data-school') || '{}') || {};
                } catch (e) {
                    d = {};
                }
                const setTxt = function (sel, val) {
                    const el = dialog.querySelector(sel);
                    if (el) {
                        el.textContent = val || '-';
                    }
                };
                setTxt('[data-sd-name]', d.name);
                setTxt('[data-sd-subtitle]', [d.city, d.province].filter(Boolean).join(', '));
                setTxt('[data-sd-level-npsn]', d.level + (d.npsn ? ' · NPSN ' + d.npsn : ' · NPSN belum tercatat'));
                setTxt('[data-sd-group]', d.source_group);
                setTxt('[data-sd-address]', d.address);
                setTxt('[data-sd-phone1]', d.phone_primary);
                setTxt('[data-sd-phone2]', d.phone_secondary);
                setTxt('[data-sd-email]', d.email ? (d.email + (d.email_type ? ' (' + d.email_type + ')' : '')) : 'Belum tersedia');

                const refWrap = dialog.querySelector('[data-sd-referral-wrap]');
                if (refWrap) {
                    refWrap.classList.toggle('hidden', !d.referral_email);
                }
                setTxt('[data-sd-referral]', [d.referral_owner, d.referral_email].filter(Boolean).join(' — '));

                const notesWrap = dialog.querySelector('[data-sd-notes-wrap]');
                if (notesWrap) {
                    notesWrap.classList.toggle('hidden', !d.notes);
                }
                setTxt('[data-sd-notes]', d.notes);

                const safeExtLink = function (selector, url) {
                    const a = dialog.querySelector(selector);
                    if (!a) {
                        return;
                    }
                    if (url && /^https?:\/\//i.test(url)) {
                        a.setAttribute('href', url);
                        a.classList.remove('hidden');
                    } else {
                        a.setAttribute('href', '#');
                        a.classList.add('hidden');
                    }
                };
                safeExtLink('[data-sd-maps]', d.maps_url);
                safeExtLink('[data-sd-profile]', d.profile_url);

                openDialog(dialog, schDetailTrigger);
            }
            return;
        }

        const schPartnerTrigger = event.target.closest('[data-school-partner-open]');
        if (schPartnerTrigger) {
            const dialog = document.getElementById('partner-school-dialog');
            if (dialog) {
                const form = dialog.querySelector('#partner-school-form');
                if (form) {
                    form.setAttribute('action', schPartnerTrigger.getAttribute('data-partner-url') || '');
                }
                const setTxt = function (sel, val) {
                    const el = dialog.querySelector(sel);
                    if (el) {
                        el.textContent = val || '';
                    }
                };
                const grp = schPartnerTrigger.getAttribute('data-school-group') || '';
                const lvl = schPartnerTrigger.getAttribute('data-school-level') || '';
                const npsn = schPartnerTrigger.getAttribute('data-school-npsn') || '';
                const loc = schPartnerTrigger.getAttribute('data-school-location') || '';
                const emailType = schPartnerTrigger.getAttribute('data-school-email-type') || '';
                const notes = schPartnerTrigger.getAttribute('data-school-notes') || '';
                const dupId = schPartnerTrigger.getAttribute('data-duplicate-unit-id') || '';
                const dupName = schPartnerTrigger.getAttribute('data-duplicate-unit-name') || '';

                setTxt('[data-ps-subtitle]', loc);
                setTxt('[data-ps-name]', schPartnerTrigger.getAttribute('data-school-name'));
                setTxt('[data-ps-meta]', [lvl, npsn ? 'NPSN ' + npsn : 'Tanpa NPSN', grp].filter(Boolean).join(' · '));

                const confirmWarn = dialog.querySelector('[data-ps-confirm-warn]');
                if (confirmWarn) {
                    confirmWarn.classList.toggle('hidden', grp !== 'Perlu konfirmasi');
                }
                setTxt('[data-ps-confirm-notes]', notes || 'Pastikan status kemitraan sekolah ini sebelum melanjutkan.');

                const emailWarn = dialog.querySelector('[data-ps-email-warn]');
                if (emailWarn) {
                    if (emailType === 'Rujukan') {
                        emailWarn.textContent = 'Email sekolah ini bersifat rujukan dan tidak akan disalin sebagai email unit MPZ.';
                        emailWarn.classList.remove('hidden');
                    } else if (emailType === 'Bersama') {
                        emailWarn.textContent = 'Email ini dipakai bersama beberapa sekolah. Pastikan email penerima akun login unik saat membuat akun.';
                        emailWarn.classList.remove('hidden');
                    } else {
                        emailWarn.classList.add('hidden');
                    }
                }

                const dupBox = dialog.querySelector('[data-ps-dup-box]');
                const dupInput = dialog.querySelector('[data-ps-dup-id]');
                const chanSel = dialog.querySelector('#ps_channel_id');
                const regSel = dialog.querySelector('#ps_region_id');
                const affSel = dialog.querySelector('#ps_aff');
                const intSel = dialog.querySelector('#ps_internal_type');
                const createFields = dialog.querySelector('[data-ps-create-fields]');
                const syncPartnerMode = function () {
                    const checked = dialog.querySelector('input[data-ps-mode-radio]:checked');
                    const isLink = dupId !== '' && checked && checked.value === 'link';
                    if (createFields) {
                        createFields.classList.toggle('hidden', isLink);
                    }
                    if (chanSel) {
                        chanSel.required = !isLink;
                        chanSel.disabled = isLink;
                    }
                    if (regSel) {
                        regSel.disabled = isLink;
                    }
                    if (affSel) {
                        affSel.required = !isLink;
                        affSel.disabled = isLink;
                    }
                    if (intSel) {
                        const isInt = !isLink && affSel && affSel.value === 'INTERNAL';
                        intSel.required = isInt;
                        intSel.disabled = !isInt;
                    }
                };
                if (dupInput) {
                    dupInput.value = dupId;
                }
                if (dupBox) {
                    dupBox.classList.toggle('hidden', dupId === '');
                }
                setTxt('[data-ps-dup-name]', dupName);
                dialog.querySelectorAll('input[data-ps-mode-radio]').forEach(function (r) {
                    r.checked = dupId !== '' ? r.value === 'link' : r.value === 'create';
                    if (!r.dataset.psModeBound) {
                        r.dataset.psModeBound = '1';
                        r.addEventListener('change', syncPartnerMode);
                    }
                });

                if (regSel) {
                    const schRegId = schPartnerTrigger.getAttribute('data-school-region-id') || '0';
                    regSel.value = Array.from(regSel.options).some(function (o) { return o.value === schRegId; }) ? schRegId : '0';
                }
                if (chanSel) {
                    if (grp === 'YPI Al Azhar') {
                        const mitraOpt = Array.from(chanSel.options).find(function (o) {
                            return (o.getAttribute('data-code') || '').toUpperCase() === 'INTERNAL_MITRA';
                        }) || Array.from(chanSel.options).find(function (o) {
                            return (o.getAttribute('data-parent-type') || '').toUpperCase() === 'INTERNAL';
                        });
                        chanSel.value = mitraOpt ? mitraOpt.value : '';
                    } else {
                        chanSel.value = '';
                    }
                }
                if (affSel) {
                    if (grp === 'YPI Al Azhar') {
                        affSel.value = 'INTERNAL';
                        if (intSel) {
                            intSel.value = 'MITRA';
                        }
                    } else {
                        affSel.value = '';
                    }
                    affSel.dispatchEvent(new Event('change'));
                }
                syncPartnerMode();

                openDialog(dialog, schPartnerTrigger);
            }
            return;
        }

        const schBulkClear = event.target.closest('[data-school-bulk-clear]');
        if (schBulkClear) {
            document.querySelectorAll('[data-school-check], [data-school-check-all]').forEach(function (cb) {
                cb.checked = false;
            });
            const bar = document.getElementById('school-bulk-bar');
            const cnt = document.getElementById('school-bulk-count');
            if (cnt) {
                cnt.textContent = '0';
            }
            if (bar) {
                bar.classList.add('hidden');
            }
            return;
        }

        const schBulkOpen = event.target.closest('[data-school-bulk-open]');
        if (schBulkOpen) {
            const dialog = document.getElementById('bulk-partner-dialog');
            const host = dialog ? dialog.querySelector('[data-bulk-hidden-ids]') : null;
            const cntEl = document.getElementById('bulk-partner-count');
            const seen = new Set();
            document.querySelectorAll('[data-school-check]:checked').forEach(function (cb) {
                if (cb.value) {
                    seen.add(cb.value);
                }
            });
            const ids = Array.from(seen);
            if (dialog && host && ids.length > 0) {
                host.replaceChildren();
                ids.forEach(function (id) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'school_ids[]';
                    input.value = id;
                    host.appendChild(input);
                });
                if (cntEl) {
                    cntEl.textContent = String(ids.length);
                }
                const bulkChanSel = dialog.querySelector('#bulk_ps_channel_id');
                if (bulkChanSel) {
                    bulkChanSel.value = '';
                }
                const affSel = dialog.querySelector('#bulk_ps_aff');
                if (affSel) {
                    affSel.value = '';
                    affSel.dispatchEvent(new Event('change'));
                }
                openDialog(dialog, schBulkOpen);
            }
            return;
        }

        const resetRoleModesBtn = event.target.closest('[data-reset-role-modes]');
        if (resetRoleModesBtn) {
            const form = resetRoleModesBtn.closest('[data-role-access-form]');
            if (form && typeof form._syncRoleAccess === 'function') {
                form._syncRoleAccess(true);
                announceStatus('Hak akses menu dikembalikan ke bawaan peran.');
            }
            return;
        }

        const provQuickAddBtn = event.target.closest('[data-province-quick-add]');
        if (provQuickAddBtn) {
            const form = provQuickAddBtn.closest('[data-role-access-form]');
            const sourceId = provQuickAddBtn.getAttribute('data-source-select') || '';
            const targetId = provQuickAddBtn.getAttribute('data-target-select') || '';
            const sourceSel = sourceId ? document.getElementById(sourceId) : null;
            const targetSel = targetId ? document.getElementById(targetId) : null;
            if (form && sourceSel && targetSel && sourceSel.value !== '') {
                let provMap = {};
                try {
                    provMap = JSON.parse(form.getAttribute('data-province-units') || '{}') || {};
                } catch (e) {
                    provMap = {};
                }
                const provName = sourceSel.value;
                const unitIds = Array.isArray(provMap[provName]) ? provMap[provName].map(String) : [];
                if (unitIds.length > 0) {
                    if (targetSel.tomselect) {
                        const existing = Array.isArray(targetSel.tomselect.items) ? targetSel.tomselect.items.map(String) : [];
                        const merged = Array.from(new Set(existing.concat(unitIds)));
                        targetSel.tomselect.setValue(merged, true);
                        targetSel.tomselect.refreshOptions(false);
                        targetSel.tomselect.control.classList.remove('is-invalid');
                    } else {
                        Array.from(targetSel.options).forEach(function (opt) {
                            if (unitIds.indexOf(opt.value) !== -1) {
                                opt.selected = true;
                            }
                        });
                    }
                    const errEl = targetSel.parentElement ? targetSel.parentElement.querySelector('[data-unit-error]') : null;
                    if (errEl) {
                        errEl.textContent = '';
                        errEl.classList.add('hidden');
                    }
                    announceStatus(unitIds.length + ' unit MPZ dari Provinsi ' + provName + ' ditambahkan.');
                }
                if (sourceSel.tomselect) {
                    sourceSel.tomselect.clear(true);
                } else {
                    sourceSel.value = '';
                }
            }
            return;
        }

        const userEditTrigger = event.target.closest('[data-user-edit-open]');
        if (userEditTrigger) {
            const dialog = document.getElementById('edit-user-dialog');
            if (dialog) {
                const form = dialog.querySelector('#edit-user-form');
                const setField = function (id, val) {
                    const el = dialog.querySelector('#' + id);
                    if (el) {
                        el.value = val || '';
                    }
                };
                if (form) {
                    form.setAttribute('action', userEditTrigger.getAttribute('data-edit-url') || '');
                }
                setField('edit_usr_name', userEditTrigger.getAttribute('data-full-name'));
                setField('edit_usr_username', userEditTrigger.getAttribute('data-username'));
                setField('edit_usr_email', userEditTrigger.getAttribute('data-email'));
                setField('edit_usr_password', '');
                const pwEl = dialog.querySelector('#edit_usr_password');
                if (pwEl) {
                    pwEl.type = 'password';
                }
                const pwToggle = dialog.querySelector('[data-toggle-password="edit_usr_password"]');
                if (pwToggle) {
                    pwToggle.setAttribute('aria-pressed', 'false');
                    pwToggle.setAttribute('aria-label', 'Lihat password');
                    const icon = pwToggle.querySelector('.ms-icon');
                    if (icon) {
                        icon.textContent = 'visibility';
                    }
                }
                const sendCb = dialog.querySelector('#edit_usr_send_email');
                if (sendCb) {
                    sendCb.checked = false;
                }

                let parsedIds = [];
                try {
                    const rawIds = JSON.parse(userEditTrigger.getAttribute('data-unit-ids') || '[]');
                    if (Array.isArray(rawIds)) {
                        parsedIds = rawIds.map(String);
                    }
                } catch (e) {
                    parsedIds = [];
                }

                let parsedRegIds = [];
                try {
                    const rawRegIds = JSON.parse(userEditTrigger.getAttribute('data-region-ids') || '[]');
                    if (Array.isArray(rawRegIds)) {
                        parsedRegIds = rawRegIds.map(String);
                    }
                } catch (e) {
                    parsedRegIds = [];
                }

                const regSel = dialog.querySelector('#edit_koord_regions');
                if (regSel) {
                    if (regSel.tomselect) {
                        regSel.tomselect.clear(true);
                        if (parsedRegIds.length > 0) {
                            regSel.tomselect.setValue(parsedRegIds, true);
                        }
                    } else {
                        Array.from(regSel.options).forEach(function (o) {
                            o.selected = parsedRegIds.indexOf(o.value) !== -1;
                        });
                    }
                }

                const unitSel = dialog.querySelector('#edit_usr_units, #edit_koord_units');
                if (unitSel) {
                    if (unitSel.tomselect) {
                        unitSel.tomselect.clear(true);
                        if (parsedIds.length > 0) {
                            unitSel.tomselect.setValue(parsedIds, true);
                        }
                        unitSel.tomselect.control.classList.remove('is-invalid');
                    } else {
                        Array.from(unitSel.options).forEach(function (o) {
                            o.selected = parsedIds.indexOf(o.value) !== -1;
                        });
                    }
                    const unitErr = unitSel.parentElement ? unitSel.parentElement.querySelector('[data-unit-error]') : null;
                    if (unitErr) {
                        unitErr.textContent = '';
                        unitErr.classList.add('hidden');
                    }
                }

                if (form && form.hasAttribute('data-role-access-form')) {
                    const roleId = userEditTrigger.getAttribute('data-role-id') || '';
                    const roleCode = userEditTrigger.getAttribute('data-role-code') || '';
                    const isSelf = userEditTrigger.getAttribute('data-is-self') === '1';
                    const roleSel = form.querySelector('#edit_usr_role');
                    const hiddenRole = form.querySelector('[data-role-id-hidden]');
                    const selfNote = form.querySelector('[data-self-super-note]');
                    const provQuick = form.querySelector('#edit_koord_prov_quick');
                    if (provQuick) {
                        if (provQuick.tomselect) {
                            provQuick.tomselect.clear(true);
                        } else {
                            provQuick.value = '';
                        }
                    }
                    if (roleSel) {
                        if (roleId !== '') {
                            if (roleSel.tomselect) {
                                roleSel.tomselect.setValue(roleId, true);
                            } else {
                                roleSel.value = roleId;
                            }
                        }
                        const lockSelfSuper = isSelf && roleCode === 'super_admin';
                        roleSel.disabled = lockSelfSuper;
                        if (roleSel.tomselect) {
                            if (lockSelfSuper) {
                                roleSel.tomselect.disable();
                            } else {
                                roleSel.tomselect.enable();
                            }
                        }
                        if (hiddenRole) {
                            hiddenRole.name = lockSelfSuper ? 'role_id' : '';
                            hiddenRole.value = lockSelfSuper ? roleId : '';
                        }
                        if (selfNote) {
                            selfNote.classList.toggle('hidden', !lockSelfSuper);
                        }
                    }

                    let parsedModes = {};
                    try {
                        parsedModes = JSON.parse(userEditTrigger.getAttribute('data-menu-modes') || '{}') || {};
                    } catch (e) {
                        parsedModes = {};
                    }
                    if (typeof form._applyMenuModes === 'function') {
                        form._applyMenuModes(parsedModes);
                    }
                    if (typeof form._syncRoleAccess === 'function') {
                        form._syncRoleAccess(false);
                    }
                }

                openDialog(dialog, userEditTrigger);
                const nameEl = dialog.querySelector('#edit_usr_name');
                if (nameEl) {
                    nameEl.focus();
                }
            }
            return;
        }

        const mpzEditTrigger = event.target.closest('[data-mpz-edit-open]');
        if (mpzEditTrigger) {
            const dialog = document.getElementById('edit-mpz-dialog');
            if (dialog) {
                const form = dialog.querySelector('#edit_mpz_form');
                const setVal = function (id, val) {
                    const el = dialog.querySelector('#' + id);
                    if (!el) {
                        return;
                    }
                    const next = val || '';
                    if (el.tomselect) {
                        el.tomselect.setValue(next, true);
                    } else {
                        el.value = next;
                    }
                };
                if (form) {
                    form.setAttribute('action', mpzEditTrigger.getAttribute('data-edit-url') || '');
                }
                setVal('edit_mpz_unit_id', mpzEditTrigger.getAttribute('data-unit-id'));
                setVal('edit_mpz_category_id', mpzEditTrigger.getAttribute('data-category-id'));
                setVal('edit_mpz_name', mpzEditTrigger.getAttribute('data-name'));
                setVal('edit_mpz_postal_code', mpzEditTrigger.getAttribute('data-postal-code'));
                setVal('edit_mpz_address', mpzEditTrigger.getAttribute('data-address'));
                setVal('edit_mpz_pic_name', mpzEditTrigger.getAttribute('data-pic-name'));
                setVal('edit_mpz_phone', mpzEditTrigger.getAttribute('data-phone'));
                setVal('edit_mpz_email', mpzEditTrigger.getAttribute('data-email'));
                setVal('edit_mpz_username', mpzEditTrigger.getAttribute('data-username'));
                setVal('edit_mpz_password', '');
                setVal('edit_mpz_bank_name', '');
                setVal('edit_mpz_account_number', '');
                setVal('edit_mpz_account_holder', '');

                const bankName = (mpzEditTrigger.getAttribute('data-bank-name') || '').trim();
                const bankLast4 = (mpzEditTrigger.getAttribute('data-bank-last4') || '').trim();
                const bankNote = dialog.querySelector('[data-mpz-edit-bank-note]');
                const bankLabel = dialog.querySelector('[data-mpz-edit-bank-label]');
                if (bankLabel) {
                    bankLabel.textContent = bankLast4 ? ((bankName ? bankName + ' · ' : '') + '****' + bankLast4) : '';
                }
                if (bankNote) {
                    bankNote.hidden = !bankLast4;
                }

                const activePics = parseInt(mpzEditTrigger.getAttribute('data-active-pics') || '0', 10) || 0;
                const multiNote = dialog.querySelector('[data-mpz-edit-pic-note]');
                const countEl = dialog.querySelector('[data-mpz-edit-pic-count]');
                if (countEl) {
                    countEl.textContent = String(activePics);
                }
                if (multiNote) {
                    multiNote.hidden = activePics <= 1;
                }

                const aff = (mpzEditTrigger.getAttribute('data-affiliation') || 'INTERNAL').toUpperCase();
                const chanId = (mpzEditTrigger.getAttribute('data-channel-id') || '').trim();
                dialog.querySelectorAll('input[name="affiliation_type"]').forEach(function (radio) {
                    radio.checked = radio.value === aff;
                });
                const internalType = (mpzEditTrigger.getAttribute('data-internal-type') || '').toUpperCase();
                const intRadios = Array.from(dialog.querySelectorAll('input[name="internal_type"]'));
                const matchedExactInt = chanId && intRadios.some(function (r) {
                    return (r.getAttribute('data-channel-id') || '') === chanId;
                });
                intRadios.forEach(function (radio) {
                    if (aff !== 'INTERNAL') {
                        radio.checked = false;
                    } else if (matchedExactInt) {
                        radio.checked = (radio.getAttribute('data-channel-id') || '') === chanId;
                    } else {
                        radio.checked = radio.value === internalType;
                    }
                });
                dialog.querySelectorAll('input[data-mitra-external-channel="1"]').forEach(function (radio) {
                    radio.checked = aff === 'EXTERNAL' && radio.value === chanId;
                });

                const mitraContainer = dialog.querySelector('[data-mpz-mitra-controller]');
                if (mitraContainer && typeof mitraContainer._syncMitraState === 'function') {
                    mitraContainer._syncMitraState();
                }
                if (mitraContainer && typeof mitraContainer._hydrateWilayah === 'function') {
                    mitraContainer._hydrateWilayah({
                        province: mpzEditTrigger.getAttribute('data-province') || '',
                        city: mpzEditTrigger.getAttribute('data-city') || '',
                        district: mpzEditTrigger.getAttribute('data-district') || '',
                        subdistrict: mpzEditTrigger.getAttribute('data-subdistrict') || '',
                    });
                }
                openDialog(dialog, mpzEditTrigger);
                if (mpzEditTrigger.hasAttribute('data-focus-password')) {
                    const pwInput = dialog.querySelector('#edit_mpz_password');
                    if (pwInput) {
                        pwInput.focus();
                    }
                } else if (mpzEditTrigger.hasAttribute('data-focus-username')) {
                    const userInput = dialog.querySelector('#edit_mpz_username');
                    if (userInput) {
                        userInput.focus();
                    }
                }
            }
            return;
        }

        const mpzClearBtn = event.target.closest('[data-mpz-modal-clear]');
        if (mpzClearBtn) {
            const form = mpzClearBtn.closest('form');
            if (form) {
                form.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), textarea').forEach(function (field) {
                    field.value = '';
                    field.removeAttribute('aria-invalid');
                    field.removeAttribute('data-touched');
                });
                form.querySelectorAll('input[type="checkbox"]').forEach(function (box) {
                    box.checked = false;
                });
                form.querySelectorAll('input[name$="_primary_group"], input[data-mitra-school-radio], input[name="internal_type"], input[data-mitra-external-channel="1"]').forEach(function (radio) {
                    radio.checked = false;
                });
                form.querySelectorAll('input[data-mitra-channel-hidden="1"]').forEach(function (inp) {
                    inp.value = '';
                });
                form.querySelectorAll('input[name="affiliation_type"]').forEach(function (radio) {
                    radio.checked = radio.value === 'INTERNAL';
                });
                form.querySelectorAll('select').forEach(function (sel) {
                    const nextVal = sel.name === 'partnership_status' ? 'ACTIVE' : (sel.name === 'region_id' ? '0' : '');
                    if (sel.tomselect) {
                        if (nextVal === '') {
                            sel.tomselect.clear(true);
                        } else {
                            sel.tomselect.setValue(nextVal, true);
                        }
                    } else {
                        sel.value = nextVal;
                    }
                    sel.removeAttribute('aria-invalid');
                });
                const multiNote = form.querySelector('[data-mpz-edit-pic-note]');
                if (multiNote) {
                    multiNote.hidden = true;
                }
                const bankNote = form.querySelector('[data-mpz-edit-bank-note]');
                if (bankNote) {
                    bankNote.hidden = true;
                }
                const mitraContainer = form.querySelector('[data-mpz-mitra-controller]');
                if (mitraContainer && typeof mitraContainer._syncMitraState === 'function') {
                    mitraContainer._syncMitraState();
                }
                if (mitraContainer && typeof mitraContainer._hydrateWilayah === 'function') {
                    mitraContainer._hydrateWilayah({
                        province: '',
                        city: '',
                        district: '',
                        subdistrict: '',
                    });
                }
                const firstField = form.querySelector('input[data-mitra-name-input], input:not([type="hidden"]):not([disabled])');
                if (firstField) {
                    firstField.focus();
                }
            }
            return;
        }

        const mpzToggleTrigger = event.target.closest('[data-mpz-toggle-status]');
        if (mpzToggleTrigger) {
            const statusUrl = mpzToggleTrigger.getAttribute('data-status-url') || '';
            const unitName = mpzToggleTrigger.getAttribute('data-unit-name') || 'Unit MPZ';
            const targetStatus = (mpzToggleTrigger.getAttribute('data-target-status') || 'INACTIVE').toUpperCase();
            const isDeactivating = targetStatus === 'INACTIVE';
            const returnTo = mpzToggleTrigger.hasAttribute('data-return-list')
                ? (window.location.pathname + window.location.search)
                : '';

            const titleText = isDeactivating ? 'Nonaktifkan Unit MPZ?' : 'Aktifkan Unit MPZ?';
            const descText = isDeactivating
                ? unitName + ' akan ditandai Nonaktif. Data unit, riwayat, dan akun PIC tetap tersimpan sehingga bisa diaktifkan kembali kapan saja.'
                : unitName + ' akan diaktifkan kembali pada daftar Data MPZ.';
            const confirmText = isDeactivating ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan';
            const confirmColor = isDeactivating ? '#dc2626' : '#15803d';

            if (window.Swal && typeof window.Swal.fire === 'function') {
                const openDialog = document.querySelector('dialog[open]');
                window.Swal.fire({
                    target: openDialog || document.body,
                    heightAuto: !openDialog,
                    icon: isDeactivating ? 'warning' : 'question',
                    title: titleText,
                    text: descText,
                    input: 'text',
                    inputLabel: 'Catatan (opsional)',
                    inputPlaceholder: isDeactivating ? 'Contoh: Kemitraan jeda sementara' : 'Contoh: Kemitraan aktif kembali',
                    showCancelButton: true,
                    confirmButtonText: confirmText,
                    cancelButtonText: 'Batal',
                    confirmButtonColor: confirmColor,
                    cancelButtonColor: '#475569',
                    reverseButtons: true,
                    focusCancel: true,
                    inputValidator: function (value) {
                        if ((value || '').trim().length > 500) {
                            return 'Catatan maksimal 500 karakter.';
                        }
                        return null;
                    },
                }).then(function (result) {
                    if (!result.isConfirmed) {
                        return;
                    }
                    const hiddenForm = document.createElement('form');
                    hiddenForm.method = 'post';
                    hiddenForm.action = statusUrl;
                    hiddenForm.style.display = 'none';
                    const csrfInput = document.createElement('input');
                    csrfInput.type = 'hidden';
                    csrfInput.name = CSRF_INPUT_NAME;
                    csrfInput.value = getMetaCsrf();
                    const statusInput = document.createElement('input');
                    statusInput.type = 'hidden';
                    statusInput.name = 'partnership_status';
                    statusInput.value = targetStatus;
                    const reasonInput = document.createElement('input');
                    reasonInput.type = 'hidden';
                    reasonInput.name = 'reason';
                    reasonInput.value = (result.value || '').trim();
                    const returnInput = document.createElement('input');
                    returnInput.type = 'hidden';
                    returnInput.name = 'return_to';
                    returnInput.value = returnTo;
                    hiddenForm.append(csrfInput, statusInput, reasonInput, returnInput);
                    document.body.appendChild(hiddenForm);
                    hiddenForm.submit();
                });
                return;
            }

            const fallbackId = mpzToggleTrigger.getAttribute('data-fallback-dialog') || 'toggle-mpz-status-dialog';
            const dialog = document.getElementById(fallbackId);
            if (dialog) {
                const form = dialog.querySelector('form');
                const titleEl = dialog.querySelector('[data-mpz-toggle-title]');
                const descEl = dialog.querySelector('[data-mpz-toggle-desc]');
                const statusEl = dialog.querySelector('[data-mpz-toggle-status-input]');
                const returnEl = dialog.querySelector('[data-mpz-toggle-return-input]');
                const submitEl = dialog.querySelector('[data-mpz-toggle-submit]');
                const reasonEl = dialog.querySelector('input[name="reason"]');
                if (form) {
                    form.setAttribute('action', statusUrl);
                }
                if (titleEl) {
                    titleEl.textContent = titleText;
                }
                if (descEl) {
                    descEl.textContent = descText;
                }
                if (statusEl) {
                    statusEl.value = targetStatus;
                }
                if (returnEl) {
                    returnEl.value = returnTo;
                }
                if (submitEl) {
                    submitEl.textContent = confirmText;
                }
                if (reasonEl) {
                    reasonEl.value = '';
                }
                openDialog(dialog, mpzToggleTrigger);
            }
            return;
        }

        const openTrigger = event.target.closest('[data-dialog-open]');
        if (openTrigger) {
            const dialog = document.getElementById(openTrigger.dataset.dialogOpen);
            openDialog(dialog, openTrigger);
            if (dialog && dialog.id === 'add-user-dialog') {
                const unitSel = dialog.querySelector('#add_usr_unit');
                if (unitSel && unitSel.tomselect && unitSel.tomselect.items.length === 0) {
                    unitSel.tomselect.focus();
                }
            }
            return;
        }

        const closeTrigger = event.target.closest('[data-dialog-close]');
        if (closeTrigger) {
            closeDialog(closeTrigger.closest('dialog'));
            return;
        }

        if (event.target.tagName === 'DIALOG' && event.target.classList.contains('app-dialog')) {
            const rect = event.target.getBoundingClientRect();
            const inside = event.clientX >= rect.left && event.clientX <= rect.right
                && event.clientY >= rect.top && event.clientY <= rect.bottom;
            if (!inside) {
                closeDialog(event.target);
            }
            return;
        }

        const toastClose = event.target.closest('[data-toast-close]');
        if (toastClose) {
            const toast = toastClose.closest('.toast-item');
            if (toast) {
                toast.classList.add('is-closing');
                setTimeout(function () {
                    toast.remove();
                }, 160);
            }
            return;
        }

        const copyBtn = event.target.closest('[data-copy-target]');
        if (copyBtn) {
            const targetId = copyBtn.getAttribute('data-copy-target');
            const targetEl = targetId ? document.getElementById(targetId) : null;
            if (targetEl && navigator.clipboard) {
                navigator.clipboard.writeText(targetEl.textContent.trim()).then(function () {
                    const labelSpan = copyBtn.querySelector('span:last-child') || copyBtn;
                    const orig = labelSpan.textContent;
                    labelSpan.textContent = 'Tersalin';
                    setTimeout(function () {
                        labelSpan.textContent = orig;
                    }, 2500);
                });
            }
        }
    });

    document.addEventListener('close', function (event) {
        if (event.target.tagName === 'DIALOG' && lastDialogTrigger) {
            if (document.body.contains(lastDialogTrigger)) {
                lastDialogTrigger.focus();
            }
            lastDialogTrigger = null;
        }
    }, true);

    document.addEventListener('keydown', function (event) {
        const els = getSidebarEls();
        if (event.key === 'Escape' && els.sidebar && els.sidebar.classList.contains('is-open')) {
            setSidebarOpen(false, true);
            return;
        }

        if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 'b' && window.innerWidth >= 960) {
            const tag = (document.activeElement && document.activeElement.tagName) || '';
            if (tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT' && !document.querySelector('dialog[open]')) {
                if (getSidebarCollapseBtn()) {
                    event.preventDefault();
                    toggleSidebarCollapse();
                    return;
                }
            }
        }

        // Pressing "/" focuses active search input on the next frame so "/" is never inserted.
        if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey) {
            const tag = (document.activeElement && document.activeElement.tagName) || '';
            if (tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT' && !document.querySelector('dialog[open]')) {
                const searchInput = document.querySelector('[data-shortcut-search]');
                if (searchInput) {
                    event.preventDefault();
                    event.stopPropagation();
                    window.requestAnimationFrame(function () {
                        const filters = searchInput.closest('details');
                        if (filters) {
                            filters.open = true;
                        }
                        searchInput.focus();
                    });
                }
            }
        }
    }, true);

    document.addEventListener('blur', function (event) {
        const field = event.target;
        if (!field.matches || !field.matches('.form-input[required], .form-select[required], .form-textarea[required]') || field.matches('.mpz-page .form-select')) {
            return;
        }
        field.dataset.touched = '1';
        field.setAttribute('aria-invalid', field.checkValidity() ? 'false' : 'true');
    }, true);

    document.addEventListener('invalid', function (event) {
        if (event.target.matches('.mpz-page .form-select, .region-dialog .form-select[required], .app-dialog .form-input[required], .app-dialog .form-textarea[required]')) {
            event.target.setAttribute('aria-invalid', 'true');
        }
    }, true);

    document.addEventListener('change', function (event) {
        const field = event.target;
        if (field.matches('.mpz-page .form-select[aria-invalid="true"]') && field.validity.valid) {
            field.removeAttribute('aria-invalid');
        }
    });

    document.addEventListener('input', function (event) {
        const field = event.target;
        if (field.matches && field.matches('input[type="tel"]')) {
            const cleaned = field.value.replace(/[^0-9+\s().-]/g, '');
            if (cleaned !== field.value) {
                field.value = cleaned;
            }
        }
        if (field.type === 'search' && field.closest && field.closest('.search-inline')) {
            syncSearchClearButtons(field.closest('.search-inline').parentElement);
        }
        if (field.dataset && field.dataset.touched === '1' && field.matches('.form-input, .form-select, .form-textarea')) {
            field.setAttribute('aria-invalid', field.checkValidity() ? 'false' : 'true');
        }
        if (field.getAttribute && field.getAttribute('aria-invalid') === 'true' && field.matches('.app-dialog .form-input[required], .app-dialog .form-select[required], .app-dialog .form-textarea[required]')) {
            field.setAttribute('aria-invalid', field.checkValidity() ? 'false' : 'true');
        }
    });

    document.addEventListener('input', function (event) {
        const el = event.target;
        if (!el || !el.matches || !el.matches('input[data-digits-only="1"], input[name="account_number"]')) {
            return;
        }
        const raw = el.value;
        const clean = raw.replace(/\D+/g, '');
        if (clean !== raw) {
            const caret = el.selectionStart;
            const digitsBefore = caret === null ? null : raw.slice(0, caret).replace(/\D+/g, '').length;
            el.value = clean;
            if (digitsBefore !== null && typeof el.setSelectionRange === 'function') {
                el.setSelectionRange(digitsBefore, digitsBefore);
            }
        }
    });

    document.addEventListener('submit', function (event) {
        const form = event.target;
        const hostDialog = form && form.closest ? form.closest('dialog[open]') : null;
        if (form && form.querySelectorAll) {
            const requiredSelect = Array.from(form.querySelectorAll('select[data-mpz-required="1"]')).find(function (sel) {
                if (sel.disabled || sel.closest('[hidden]') || sel.closest('.hidden')) {
                    return false;
                }
                if (sel.tomselect) {
                    return sel.tomselect.items.filter(Boolean).length === 0;
                }
                return sel.multiple ? sel.selectedOptions.length === 0 : !sel.value;
            });
            if (requiredSelect) {
                event.preventDefault();
                event.stopPropagation();
                event.stopImmediatePropagation();
                const isKoordPicker = requiredSelect.hasAttribute('data-koord-unit-select');
                const labelEl = requiredSelect.id ? form.querySelector('label[for="' + requiredSelect.id + '"]') : null;
                const cleanLabel = labelEl ? labelEl.textContent.replace(/\*/g, '').trim() : '';
                const fieldLabel = isKoordPicker
                    ? 'Pilih minimal 1 unit MPZ binaan.'
                    : (cleanLabel !== ''
                        ? ('Pilih ' + cleanLabel + ' terlebih dahulu.')
                        : (requiredSelect.multiple ? 'Pilih minimal 1 pilihan.' : 'Lengkapi pilihan wajib terlebih dahulu.'));
                const errorEl = requiredSelect.parentElement ? requiredSelect.parentElement.querySelector('[data-unit-error]') : null;
                if (errorEl) {
                    errorEl.textContent = fieldLabel;
                    errorEl.classList.remove('hidden');
                }
                if (requiredSelect.tomselect) {
                    requiredSelect.tomselect.control.classList.add('is-invalid');
                    requiredSelect.tomselect.focus();
                } else {
                    requiredSelect.focus();
                }
                if (!errorEl && window.Swal && typeof window.Swal.fire === 'function') {
                    window.Swal.fire({
                        target: hostDialog || document.body,
                        heightAuto: !hostDialog,
                        icon: 'warning',
                        title: 'Data Belum Lengkap',
                        text: fieldLabel,
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#2563eb',
                    });
                }
                announceStatus(fieldLabel);
                return;
            }
        }
        const msg = form.getAttribute && form.getAttribute('data-confirm');
        if (!msg) {
            return;
        }
        if (form.dataset.swalConfirmed === '1') {
            delete form.dataset.swalConfirmed;
            return;
        }
        // Capture-phase stop ensures hx-boost never fires the POST before user confirms.
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        if (window.Swal && typeof window.Swal.fire === 'function') {
            const confirmText = form.getAttribute('data-confirm-btn') || 'Ya, Lanjutkan';
            const confirmColor = form.getAttribute('data-confirm-color') || '#b91c1c';
            window.Swal.fire({
                target: hostDialog || document.body,
                heightAuto: !hostDialog,
                icon: 'warning',
                title: 'Konfirmasi Tindakan',
                text: msg,
                showCancelButton: true,
                confirmButtonText: confirmText,
                cancelButtonText: 'Batal',
                confirmButtonColor: confirmColor,
                cancelButtonColor: '#475569',
                reverseButtons: true,
                focusCancel: true,
            }).then(function (result) {
                if (result.isConfirmed) {
                    form.dataset.swalConfirmed = '1';
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                }
            });
            return;
        }
        if (window.confirm(msg)) {
            form.dataset.swalConfirmed = '1';
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }
    }, true);

    document.body.addEventListener('htmx:beforeCleanupElement', function (event) {
        const elt = event.detail && event.detail.elt;
        if (!elt || !elt.querySelectorAll) {
            return;
        }
        if (elt.tomselect) {
            elt.tomselect.destroy();
        }
        elt.querySelectorAll('select[data-tom-select="1"]').forEach(function (selectEl) {
            if (selectEl.tomselect) {
                selectEl.tomselect.destroy();
            }
        });
        if (elt._mpzResizeObserver) {
            elt._mpzResizeObserver.disconnect();
            elt._mpzResizeObserver = null;
        }
        if (elt._mpzLeafletMap) {
            elt._mpzLeafletMap.remove();
            elt._mpzLeafletMap = null;
        }
        elt.querySelectorAll('[data-mpz-map]').forEach(function (mapEl) {
            if (mapEl._mpzResizeObserver) {
                mapEl._mpzResizeObserver.disconnect();
                mapEl._mpzResizeObserver = null;
            }
            if (mapEl._mpzLeafletMap) {
                mapEl._mpzLeafletMap.remove();
                mapEl._mpzLeafletMap = null;
            }
        });
    });

    document.body.addEventListener('htmx:configRequest', function (event) {
        const token = getMetaCsrf();
        if (token) {
            event.detail.headers['X-CSRF-TOKEN'] = token;
        }
    });

    document.body.addEventListener('htmx:afterOnLoad', function (event) {
        const xhr = event.detail && event.detail.xhr;
        if (xhr) {
            const rotated = xhr.getResponseHeader('X-CSRF-TOKEN');
            if (rotated) {
                syncCsrfToken(rotated);
            }
        }
    });

    function syncSidebarBadges(mainEl) {
        if (!mainEl) return;
        let badges = {};
        try {
            badges = JSON.parse(mainEl.getAttribute('data-nav-badges') || '{}') || {};
        } catch (e) {
            badges = {};
        }
        document.querySelectorAll('#appSidebar a[data-menu-key]').forEach(function (link) {
            const key = link.getAttribute('data-menu-key');
            const baseLabel = link.getAttribute('data-sidebar-label') || link.getAttribute('data-sidebar-tip') || '';
            const info = key ? badges[key] : null;
            const existing = link.querySelector('[data-nav-badge]');
            if (info && info.count > 0) {
                const badgeEl = existing || document.createElement('span');
                badgeEl.className = 'nav-badge is-' + (info.tone === 'rose' ? 'rose' : 'amber');
                badgeEl.setAttribute('data-nav-badge', key);
                badgeEl.setAttribute('title', info.title || '');
                badgeEl.setAttribute('aria-label', info.title || '');
                badgeEl.textContent = String(info.text || info.count);
                if (!existing) {
                    link.appendChild(badgeEl);
                }
                if (baseLabel) {
                    link.setAttribute('data-sidebar-tip', baseLabel + (info.title ? ' — ' + info.title : ''));
                }
            } else {
                if (existing) {
                    existing.remove();
                }
                if (baseLabel) {
                    link.setAttribute('data-sidebar-tip', baseLabel);
                }
            }
        });
    }

    document.body.addEventListener('htmx:afterSwap', function (event) {
        const target = event.detail && event.detail.target;
        const mainEl = document.getElementById('app-main');
        if (mainEl) {
            syncActiveSidebarLink(mainEl.getAttribute('data-active-menu'));
            syncSidebarBadges(mainEl);
        }
        if (target && target.id === 'app-main') {
            const nextAssetVer = mainEl ? mainEl.getAttribute('data-asset-ver') : '';
            if (nextAssetVer && nextAssetVer !== APP_ASSET_VERSION) {
                window.location.reload();
                return;
            }
            setSidebarOpen(false, false);
            const heading = mainEl ? mainEl.querySelector('h1') : null;
            if (heading) {
                announceStatus('Halaman dibuka: ' + heading.textContent.trim());
            }
        } else if (target?.id === 'mpz-results') {
            const resultsEl = document.getElementById('mpz-results');
            if (resultsEl) {
                const activeQuick = resultsEl.getAttribute('data-active-quick');
                const quickInput = document.querySelector('#mpz-filter-form input[name="quick"]');
                if (quickInput && activeQuick !== null) {
                    quickInput.value = activeQuick;
                }
                const exportUrl = resultsEl.getAttribute('data-export-url');
                const exportBtn = document.getElementById('mpz-export-btn');
                if (exportBtn && exportUrl) {
                    exportBtn.setAttribute('href', exportUrl);
                }
            }
            const summary = document.getElementById('mpz-result-summary');
            if (summary) {
                announceStatus(summary.textContent.trim());
            }
        }
    });

    // Init widgets after settle: htmx temporarily copies old attributes onto new elements with the same id
    // (e.g. Reset swapping #app-main) and restores them at settle, which would un-hide Tom Select's native select.
    document.body.addEventListener('htmx:afterSettle', function () {
        const mainEl = document.getElementById('app-main');
        if (mainEl) {
            syncActiveSidebarLink(mainEl.getAttribute('data-active-menu'));
            syncSidebarBadges(mainEl);
        }
        initDynamicControls(document);
    });

    document.body.addEventListener('htmx:beforeRequest', function (event) {
        const dialog = event.detail && event.detail.elt && event.detail.elt.closest
            ? event.detail.elt.closest('dialog[open]')
            : null;
        if (dialog && !event.detail.elt.closest('[data-inline-option]') && (event.detail.requestConfig.verb || '').toUpperCase() === 'POST') {
            dialog.close();
        }
    });

    document.body.addEventListener('htmx:responseError', function (event) {
        const xhr = event.detail && event.detail.xhr;
        if (xhr) {
            const rotated = xhr.getResponseHeader('X-CSRF-TOKEN');
            if (rotated) {
                syncCsrfToken(rotated);
            }
        }
        const status = xhr ? xhr.status : 0;
        if (status === 403) {
            showErrorToast('Akses ditolak atau sesi keamanan kedaluwarsa. Muat ulang halaman lalu coba lagi.');
        } else if (status >= 500) {
            showErrorToast('Terjadi kesalahan pada server. Silakan coba beberapa saat lagi.');
        } else {
            showErrorToast('Permintaan gagal diproses (HTTP ' + status + '). Periksa isian Anda.');
        }
    });

    document.body.addEventListener('htmx:sendError', function () {
        showErrorToast('Koneksi ke server terputus. Pastikan server berjalan lalu coba lagi.');
    });

    document.addEventListener('mouseover', function (event) {
        const target = event.target && event.target.closest ? event.target.closest('#appSidebar [data-sidebar-tip]') : null;
        if (target) {
            showSidebarTooltip(target);
        }
    });

    document.addEventListener('mouseout', function (event) {
        const target = event.target && event.target.closest ? event.target.closest('#appSidebar [data-sidebar-tip]') : null;
        if (target && (!event.relatedTarget || !target.contains(event.relatedTarget))) {
            hideSidebarTooltip();
        }
    });

    document.addEventListener('focusin', function (event) {
        const target = event.target && event.target.closest ? event.target.closest('#appSidebar [data-sidebar-tip]') : null;
        if (target) {
            showSidebarTooltip(target);
        }
    });

    document.addEventListener('focusout', function (event) {
        const target = event.target && event.target.closest ? event.target.closest('#appSidebar [data-sidebar-tip]') : null;
        if (target) {
            hideSidebarTooltip();
        }
    });

    document.addEventListener('scroll', hideSidebarTooltip, true);

    document.addEventListener('DOMContentLoaded', function () {
        syncSidebarCollapseUi(document.documentElement.classList.contains('sidebar-collapsed'));
        initDynamicControls(document);
    });
})();

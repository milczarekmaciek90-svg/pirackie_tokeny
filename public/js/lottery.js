(() => {
    const SVG_NS = 'http://www.w3.org/2000/svg';
    const WHEEL_CENTER = 160;
    const WHEEL_RADIUS = 154;
    const SPIN_DURATION_MS = 4200;

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function extractSlug(assetPath) {
        const clean = String(assetPath || '').split('/').pop() || '';
        return clean.replace(/\.[^.]+$/, '') || 'default';
    }

    function getRarityFill(rarity, index) {
        const palettes = {
            pospolity: ['#64748b', '#475569'],
            rzadki: ['#2563eb', '#1d4ed8'],
            epicki: ['#9333ea', '#7e22ce'],
            legendarny: ['#d97706', '#b45309']
        };
        const pair = palettes[rarity] || palettes.pospolity;
        return pair[index % 2];
    }

    function shortenLabel(name) {
        const words = String(name || '').trim().split(/\s+/);
        const text = words.length > 2 ? `${words[0]} ${words[1]}` : words.join(' ');
        return text.length > 15 ? `${text.slice(0, 14)}.` : text;
    }

    function polarPoint(cx, cy, radius, angleDeg) {
        const rad = ((angleDeg - 90) * Math.PI) / 180;
        return {
            x: cx + radius * Math.cos(rad),
            y: cy + radius * Math.sin(rad)
        };
    }

    function buildSlicePath(startAngle, endAngle) {
        const start = polarPoint(WHEEL_CENTER, WHEEL_CENTER, WHEEL_RADIUS, startAngle);
        const end = polarPoint(WHEEL_CENTER, WHEEL_CENTER, WHEEL_RADIUS, endAngle);
        const largeArc = endAngle - startAngle > 180 ? 1 : 0;
        return `M ${WHEEL_CENTER} ${WHEEL_CENTER} L ${start.x.toFixed(2)} ${start.y.toFixed(2)} A ${WHEEL_RADIUS} ${WHEEL_RADIUS} 0 ${largeArc} 1 ${end.x.toFixed(2)} ${end.y.toFixed(2)} Z`;
    }

    function buildWheelSvg(svgEl, pool) {
        svgEl.innerHTML = '';
        if (!Array.isArray(pool) || pool.length === 0) return;

        const sliceDeg = 360 / pool.length;
        pool.forEach((item, index) => {
            const startAngle = index * sliceDeg;
            const endAngle = startAngle + sliceDeg;
            const midAngle = startAngle + sliceDeg / 2;

            const path = document.createElementNS(SVG_NS, 'path');
            path.setAttribute('d', buildSlicePath(startAngle, endAngle));
            path.setAttribute('fill', getRarityFill(item.rarity, index));
            path.setAttribute('class', 'wheel-slice');
            path.dataset.itemId = String(item.id);
            svgEl.appendChild(path);

            const labelPos = polarPoint(WHEEL_CENTER, WHEEL_CENTER, WHEEL_RADIUS * 0.63, midAngle);
            const text = document.createElementNS(SVG_NS, 'text');
            text.setAttribute('x', labelPos.x.toFixed(2));
            text.setAttribute('y', labelPos.y.toFixed(2));
            text.setAttribute('text-anchor', 'middle');
            text.setAttribute('dominant-baseline', 'middle');
            text.setAttribute('class', 'wheel-label');
            text.setAttribute('transform', `rotate(${(midAngle - 90).toFixed(2)} ${labelPos.x.toFixed(2)} ${labelPos.y.toFixed(2)})`);
            text.textContent = shortenLabel(item.name);
            svgEl.appendChild(text);
        });
    }

    function computeTargetRotation(currentRotation, poolLength, winIndex) {
        const sliceDeg = 360 / poolLength;
        const centerAngle = winIndex * sliceDeg + sliceDeg / 2;
        const jitter = (Math.random() - 0.5) * sliceDeg * 0.45;
        const desiredMod = (360 - ((centerAngle + jitter) % 360) + 360) % 360;
        const currentMod = ((currentRotation % 360) + 360) % 360;
        const delta = (desiredMod - currentMod + 360) % 360;
        return currentRotation + 5 * 360 + delta;
    }

    function waitForSpinEnd(wheelEl, timeoutMs) {
        const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduced) {
            return Promise.resolve();
        }
        return new Promise((resolve) => {
            let done = false;
            const finish = () => {
                if (done) return;
                done = true;
                wheelEl.removeEventListener('transitionend', onEnd);
                resolve();
            };
            const onEnd = (event) => {
                if (event.target === wheelEl && event.propertyName === 'transform') {
                    finish();
                }
            };
            wheelEl.addEventListener('transitionend', onEnd);
            window.setTimeout(finish, timeoutMs + 150);
        });
    }

    function applyThemeCss(cssPath) {
        const existing = document.getElementById('active-theme-stylesheet');
        if (!cssPath) {
            if (existing) existing.remove();
            return;
        }
        const href = cssPath.startsWith('/') ? cssPath : `/${cssPath}`;
        if (existing) {
            existing.setAttribute('href', href);
            return;
        }
        const link = document.createElement('link');
        link.id = 'active-theme-stylesheet';
        link.rel = 'stylesheet';
        link.href = href;
        document.head.appendChild(link);
    }

    function syncInventoryTileStates(invList, type, activeId, labels) {
        invList.querySelectorAll(`[data-item-type="${type}"]`).forEach((tile) => {
            const isActive = activeId !== null && Number(tile.dataset.itemId) === Number(activeId);
            tile.classList.toggle('is-active', isActive);
            const badge = tile.querySelector('[data-active-badge]');
            if (badge) badge.hidden = !isActive;
            const btn = tile.querySelector('.js-quick-activate');
            if (btn) {
                btn.disabled = isActive;
                btn.textContent = isActive ? labels.active : labels.activate;
                btn.classList.toggle('btn-primary', !isActive);
            }
        });
    }

    function updateInventoryTile(invList, data, labels) {
        const emptyEl = document.getElementById('inventory-empty');
        if (emptyEl) emptyEl.remove();

        const item = data.item;
        let tile = invList.querySelector(`[data-item-id="${item.id}"]`);
        if (tile) {
            const qtyEl = tile.querySelector('.inv-qty');
            if (qtyEl) qtyEl.textContent = data.quantity;
        } else {
            const typeText = labels.types[item.type] || item.type;
            const rarityText = labels.rarities[item.rarity] || item.rarity;
            tile = document.createElement('article');
            tile.className = 'daily-tile';
            tile.dataset.itemId = item.id;
            tile.dataset.itemType = item.type;
            tile.innerHTML = `
                <div class="daily-date">${escapeHtml(item.name)}</div>
                <div class="muted">${escapeHtml(typeText)} • ${escapeHtml(rarityText)}</div>
                <div style="margin-top:0.35rem;font-weight:700;">${escapeHtml(labels.qty)}: <span class="inv-qty">${data.quantity}</span></div>
                <div style="margin-top:0.6rem;display:flex;align-items:center;justify-content:space-between;gap:0.4rem;">
                    <span class="active-pill" data-active-badge hidden>${escapeHtml(labels.active)}</span>
                    <button type="button" class="btn btn-primary js-quick-activate" data-item-id="${escapeHtml(item.id)}" data-item-type="${escapeHtml(item.type)}">${escapeHtml(labels.activate)}</button>
                </div>`;
            invList.prepend(tile);
        }

        tile.classList.remove('is-just-won');
        void tile.offsetWidth;
        tile.classList.add('is-just-won');
    }

    function renderResultCard(elements, data, labels) {
        const item = data.item;
        const slug = extractSlug(item.asset_path);

        elements.resultPlaceholder.hidden = true;
        elements.resultBody.hidden = false;

        if (item.type === 'postac') {
            elements.resultMedia.innerHTML = `<img src="/assets/characters/${escapeHtml(slug)}_sun.jpeg" alt="${escapeHtml(item.name)}">`;
        } else {
            elements.resultMedia.innerHTML = `<div class="theme-swatch theme-swatch--${escapeHtml(slug)}" aria-hidden="true"></div>`;
        }

        elements.resultName.textContent = item.name;
        elements.resultRarity.className = `rarity-badge rarity-${item.rarity}`;
        elements.resultRarity.textContent = labels.rarities[item.rarity] || item.rarity;
        elements.resultType.textContent = labels.types[item.type] || item.type;
        elements.resultStatus.textContent = data.is_duplicate ? labels.duplicate : labels.newItem;
        elements.resultQty.textContent = `${labels.qty}: ${data.quantity}`;
        elements.resultEquipBtn.dataset.itemId = String(item.id);
        elements.resultEquipBtn.disabled = false;

        elements.resultCard.className = `lottery-result-card lottery-result-card--${item.rarity}`;
        void elements.resultCard.offsetWidth;
        elements.resultCard.classList.add('is-revealed');
    }

    function showFeedback(feedbackEl, message, isError) {
        feedbackEl.className = `alert ${isError ? 'alert-error' : 'alert-success'}`;
        feedbackEl.textContent = message;
        feedbackEl.hidden = false;
    }

    function parseJsonAttr(value) {
        try {
            return value ? JSON.parse(value) : {};
        } catch (e) {
            return {};
        }
    }

    function readConfig(root) {
        return {
            poolUrl: root.dataset.lotteryWheelPoolUrlValue,
            spinUrl: root.dataset.lotteryWheelSpinUrlValue,
            activateUrlTemplate: root.dataset.lotteryWheelActivateUrlValue,
            inventoryCsrf: root.dataset.lotteryWheelInventoryCsrfValue || '',
            labels: {
                tokens: root.dataset.lotteryWheelTokensLabelValue || 'Tokeny',
                spin: root.dataset.lotteryWheelSpinLabelValue || 'Zakręć kołem',
                spinning: root.dataset.lotteryWheelSpinningLabelValue || 'Losowanie...',
                activate: root.dataset.lotteryWheelActivateLabelValue || 'Aktywuj',
                active: root.dataset.lotteryWheelActiveLabelValue || 'Aktywny',
                newItem: root.dataset.lotteryWheelNewLabelValue || 'Nowy przedmiot',
                duplicate: root.dataset.lotteryWheelDuplicateLabelValue || 'Duplikat',
                qty: root.dataset.lotteryWheelQtyLabelValue || 'Ilość',
                errorSpin: root.dataset.lotteryWheelErrorSpinValue || 'Nie udało się wykonać losowania.',
                errorConnection: root.dataset.lotteryWheelErrorConnectionValue || 'Błąd połączenia z serwerem.',
                errorActivate: root.dataset.lotteryWheelErrorActivateValue || 'Nie udało się aktywować przedmiotu.',
                types: parseJsonAttr(root.dataset.lotteryWheelTypeLabelsValue),
                rarities: parseJsonAttr(root.dataset.lotteryWheelRarityLabelsValue)
            }
        };
    }

    function createControllerLogic(root, elements) {
        const config = readConfig(root);
        let pool = [];
        let lotteryCsrf = '';
        let currentRotation = 0;
        let isSpinning = false;

        async function loadPool() {
            const res = await fetch(config.poolUrl, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            lotteryCsrf = data.csrf_token || '';
            pool = Array.isArray(data.pool) ? data.pool : [];
            elements.cost.textContent = data.spin_cost;
            elements.balance.textContent = data.token_balance;

            elements.poolBody.innerHTML = pool
                .map((item) => {
                    const typeText = config.labels.types[item.type] || item.type;
                    const rarityText = config.labels.rarities[item.rarity] || item.rarity;
                    return `
                        <tr>
                            <td><strong>${escapeHtml(item.name)}</strong></td>
                            <td>${escapeHtml(typeText)}</td>
                            <td><span class="rarity-badge rarity-${escapeHtml(item.rarity)}">${escapeHtml(rarityText)}</span></td>
                            <td>${Number(item.probability_percent).toFixed(2)}%</td>
                        </tr>`;
                })
                .join('');

            buildWheelSvg(elements.svg, pool);
            elements.spinBtn.disabled = pool.length === 0;
        }

        async function activateItem(itemId, buttonEl) {
            if (!itemId) return;
            if (buttonEl) buttonEl.disabled = true;

            try {
                const url = config.activateUrlTemplate.replace('999999', String(itemId));
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': config.inventoryCsrf
                    }
                });
                const data = await res.json();
                if (!res.ok) {
                    showFeedback(elements.feedback, data.error || config.labels.errorActivate, true);
                    if (buttonEl) buttonEl.disabled = false;
                    return;
                }

                applyThemeCss(data.active_theme_css_path || null);
                const activeThemeId = data.active_theme ? data.active_theme.id : null;
                const activeCharId = data.active_character && !data.active_character.is_default
                    ? data.active_character.id
                    : null;
                syncInventoryTileStates(elements.invList, 'motyw', activeThemeId, config.labels);
                syncInventoryTileStates(elements.invList, 'postac', activeCharId, config.labels);
                showFeedback(elements.feedback, data.message || config.labels.active, false);
            } catch (err) {
                showFeedback(elements.feedback, config.labels.errorConnection, true);
                if (buttonEl) buttonEl.disabled = false;
            }
        }

        async function spin() {
            if (isSpinning || pool.length === 0) return;
            isSpinning = true;
            elements.spinBtn.disabled = true;
            elements.spinBtn.textContent = config.labels.spinning;
            elements.feedback.hidden = true;
            elements.pointer.classList.remove('is-winner');
            elements.svg.querySelectorAll('.wheel-slice.is-winner').forEach((s) => s.classList.remove('is-winner'));

            try {
                const res = await fetch(config.spinUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': lotteryCsrf
                    }
                });
                const data = await res.json();

                if (!res.ok) {
                    showFeedback(elements.feedback, data.error || config.labels.errorSpin, true);
                    return;
                }

                const winIndex = pool.findIndex((item) => Number(item.id) === Number(data.item.id));
                if (winIndex >= 0) {
                    currentRotation = computeTargetRotation(currentRotation, pool.length, winIndex);
                    elements.pointer.classList.add('is-spinning');
                    elements.wheel.classList.add('is-animating');
                    elements.wheel.style.transform = `rotate(${currentRotation}deg)`;
                    await waitForSpinEnd(elements.wheel, SPIN_DURATION_MS);
                    elements.pointer.classList.remove('is-spinning');
                    elements.pointer.classList.add('is-winner');
                    const winningSlice = elements.svg.querySelector(`.wheel-slice[data-item-id="${data.item.id}"]`);
                    if (winningSlice) winningSlice.classList.add('is-winner');
                }

                elements.balance.textContent = data.token_balance;
                const topbarEl = document.getElementById('topbar-tokens');
                if (topbarEl) {
                    topbarEl.textContent = `${config.labels.tokens}: ${data.token_balance}`;
                }

                renderResultCard(elements, data, config.labels);
                updateInventoryTile(elements.invList, data, config.labels);
            } catch (err) {
                elements.pointer.classList.remove('is-spinning');
                showFeedback(elements.feedback, config.labels.errorConnection, true);
            } finally {
                isSpinning = false;
                elements.spinBtn.textContent = config.labels.spin;
                elements.spinBtn.disabled = false;
            }
        }

        function bindInventoryClicks() {
            elements.invList.addEventListener('click', (event) => {
                const btn = event.target.closest('.js-quick-activate');
                if (!btn) return;
                activateItem(btn.dataset.itemId, btn);
            });
        }

        return { loadPool, spin, activateItem, bindInventoryClicks };
    }

    if (window.Stimulus && window.Stimulus.Application && window.Stimulus.Controller) {
        const { Application, Controller } = window.Stimulus;

        class LotteryWheelController extends Controller {
            static targets = [
                'balance',
                'cost',
                'spinBtn',
                'feedback',
                'pointer',
                'wheel',
                'svg',
                'resultCard',
                'resultPlaceholder',
                'resultBody',
                'resultMedia',
                'resultName',
                'resultRarity',
                'resultType',
                'resultStatus',
                'resultQty',
                'resultEquipBtn',
                'poolBody',
                'invList'
            ];

            connect() {
                this.logic = createControllerLogic(this.element, {
                    balance: this.balanceTarget,
                    cost: this.costTarget,
                    spinBtn: this.spinBtnTarget,
                    feedback: this.feedbackTarget,
                    pointer: this.pointerTarget,
                    wheel: this.wheelTarget,
                    svg: this.svgTarget,
                    resultCard: this.resultCardTarget,
                    resultPlaceholder: this.resultPlaceholderTarget,
                    resultBody: this.resultBodyTarget,
                    resultMedia: this.resultMediaTarget,
                    resultName: this.resultNameTarget,
                    resultRarity: this.resultRarityTarget,
                    resultType: this.resultTypeTarget,
                    resultStatus: this.resultStatusTarget,
                    resultQty: this.resultQtyTarget,
                    resultEquipBtn: this.resultEquipBtnTarget,
                    poolBody: this.poolBodyTarget,
                    invList: this.invListTarget
                });
                this.logic.bindInventoryClicks();
                this.logic.loadPool();
            }

            spin() {
                this.logic.spin();
            }

            activateWonItem() {
                this.logic.activateItem(this.resultEquipBtnTarget.dataset.itemId, this.resultEquipBtnTarget);
            }
        }

        const application = Application.start();
        application.register('lottery-wheel', LotteryWheelController);
        return;
    }

    document.addEventListener('DOMContentLoaded', () => {
        const root = document.querySelector('[data-controller="lottery-wheel"]');
        if (!root) return;
        const q = (name) => root.querySelector(`[data-lottery-wheel-target="${name}"]`);
        const logic = createControllerLogic(root, {
            balance: q('balance'),
            cost: q('cost'),
            spinBtn: q('spinBtn'),
            feedback: q('feedback'),
            pointer: q('pointer'),
            wheel: q('wheel'),
            svg: q('svg'),
            resultCard: q('resultCard'),
            resultPlaceholder: q('resultPlaceholder'),
            resultBody: q('resultBody'),
            resultMedia: q('resultMedia'),
            resultName: q('resultName'),
            resultRarity: q('resultRarity'),
            resultType: q('resultType'),
            resultStatus: q('resultStatus'),
            resultQty: q('resultQty'),
            resultEquipBtn: q('resultEquipBtn'),
            poolBody: q('poolBody'),
            invList: q('invList')
        });
        logic.bindInventoryClicks();
        q('spinBtn').addEventListener('click', () => logic.spin());
        q('resultEquipBtn').addEventListener('click', () => logic.activateItem(q('resultEquipBtn').dataset.itemId, q('resultEquipBtn')));
        logic.loadPool();
    });
})();

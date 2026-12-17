(() => {
    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function applyActiveThemeStylesheet(cssPath) {
        const existing = document.getElementById('active-theme-stylesheet');
        if (!cssPath) {
            if (existing) {
                existing.remove();
            }
            return;
        }

        const normalizedHref = cssPath.startsWith('/') ? cssPath : `/${cssPath}`;
        if (existing) {
            existing.setAttribute('href', normalizedHref);
            return;
        }

        const link = document.createElement('link');
        link.id = 'active-theme-stylesheet';
        link.rel = 'stylesheet';
        link.href = normalizedHref;
        document.head.appendChild(link);
    }

    function parseJsonAttr(raw, fallback) {
        if (!raw) return fallback;
        try {
            return JSON.parse(raw);
        } catch (error) {
            return fallback;
        }
    }

    function readConfig(root) {
        const d = root.dataset;
        return {
            executeUrl: d.contractsExecuteUrlValue || '/api/lottery/contract',
            activateUrlTemplate: d.contractsActivateUrlValue || '/api/inventory/999999/activate',
            csrfToken: d.contractsCsrfValue || '',
            inventoryCsrfToken: d.contractsInventoryCsrfValue || '',
            executeLabel: d.contractsExecuteLabelValue || 'Wykonaj kontrakt',
            executingLabel: d.contractsExecutingLabelValue || 'Realizacja kontraktu...',
            confirmTemplate: d.contractsConfirmValue || 'Czy na pewno chcesz zniszczyć %count% motywów rzadkości %source% w zamian za 1 losowy motyw rzadkości %target%?',
            readyLabel: d.contractsReadyLabelValue || 'Gotowy do wymiany',
            missingTemplate: d.contractsMissingLabelValue || 'Brakuje jeszcze: %count%',
            ownedEmpty: d.contractsOwnedEmptyValue || 'Nie posiadasz jeszcze motywów tej rzadkości.',
            noTargetPool: d.contractsNoTargetValue || 'Brak zdefiniowanych motywów wyższej rzadkości w puli nagród.',
            qtyLabel: d.contractsQtyLabelValue || 'Ilość',
            newLabel: d.contractsNewLabelValue || 'Nowy przedmiot',
            duplicateLabel: d.contractsDuplicateLabelValue || 'Duplikat',
            activateLabel: d.contractsActivateLabelValue || 'Aktywuj nagrodę',
            activeLabel: d.contractsActiveLabelValue || 'Aktywny',
            successTemplate: d.contractsSuccessLabelValue || 'Zrealizowano kontrakt! Otrzymano: %name%.',
            errorGeneric: d.contractsErrorGenericValue || 'Nie udało się zrealizować kontraktu.',
            errorConnection: d.contractsErrorConnectionValue || 'Błąd połączenia z serwerem.',
            errorActivate: d.contractsErrorActivateValue || 'Nie udało się aktywować przedmiotu.',
            typeLabel: d.contractsTypeLabelValue || 'Motyw CSS',
            rarityLabels: parseJsonAttr(d.contractsRarityLabelsValue, {})
        };
    }

    function showFeedback(feedbackEl, message, isError) {
        if (!feedbackEl) return;
        feedbackEl.className = `alert ${isError ? 'alert-error' : 'alert-success'}`;
        feedbackEl.textContent = message;
        feedbackEl.hidden = false;
    }

    function renderSourceList(items, emptyText) {
        if (!Array.isArray(items) || items.length === 0) {
            return `<li class="muted">${escapeHtml(emptyText)}</li>`;
        }

        return items
            .map((item) => {
                const slug = escapeHtml(item.theme_slug || 'default');
                return `
                    <li class="contract-list-item">
                        <span class="contract-list-name">
                            <span class="contract-swatch-mini theme-swatch--${slug}" aria-hidden="true"></span>
                            <span>${escapeHtml(item.name)}</span>
                        </span>
                        <strong>x${Number(item.quantity || 0)}</strong>
                    </li>`;
            })
            .join('');
    }

    function renderTargetList(items, emptyText) {
        if (!Array.isArray(items) || items.length === 0) {
            return `<li class="muted">${escapeHtml(emptyText)}</li>`;
        }

        return items
            .map((reward) => {
                const slug = escapeHtml(reward.theme_slug || 'default');
                const prob = Number(reward.probability_percent || 0).toFixed(2);
                return `
                    <li class="contract-list-item">
                        <span class="contract-list-name">
                            <span class="contract-swatch-mini theme-swatch--${slug}" aria-hidden="true"></span>
                            <span>${escapeHtml(reward.name)}</span>
                        </span>
                        <span class="muted">${prob}%</span>
                    </li>`;
            })
            .join('');
    }

    function updateContractCards(root, contracts, config) {
        if (!Array.isArray(contracts)) return;

        contracts.forEach((contract) => {
            const card = root.querySelector(`[data-contract-card][data-source-rarity="${contract.source_rarity}"]`);
            if (!card) return;

            card.classList.toggle('is-ready', Boolean(contract.can_execute));

            const counterEl = card.querySelector('[data-contract-counter]');
            if (counterEl) {
                counterEl.textContent = `${contract.owned_count} / ${contract.required_count}`;
            }

            const fillEl = card.querySelector('[data-contract-progress-fill]');
            if (fillEl) {
                fillEl.style.width = `${contract.progress_percent}%`;
            }

            const noteEl = card.querySelector('[data-contract-status-note]');
            if (noteEl) {
                if (!contract.has_target_pool) {
                    noteEl.textContent = config.noTargetPool;
                } else if (contract.can_execute) {
                    noteEl.textContent = config.readyLabel;
                } else {
                    noteEl.textContent = config.missingTemplate.replace('%count%', String(contract.missing_count));
                }
            }

            const sourceListEl = card.querySelector('[data-contract-source-list]');
            if (sourceListEl) {
                sourceListEl.innerHTML = renderSourceList(contract.source_items, config.ownedEmpty);
            }

            const targetListEl = card.querySelector('[data-contract-target-list]');
            if (targetListEl) {
                targetListEl.innerHTML = renderTargetList(contract.target_items, config.noTargetPool);
            }

            const submitBtn = card.querySelector('[data-contract-submit-btn]');
            if (submitBtn) {
                submitBtn.disabled = !contract.can_execute;
            }
        });
    }

    function createContractsLogic(root, elements) {
        const config = readConfig(root);
        let wonItemId = null;

        function renderResult(data) {
            const item = data.item || null;
            if (!item || !elements.resultCard) return;

            wonItemId = item.id;
            const slug = item.theme_slug || 'default';
            const rarityText = config.rarityLabels[item.rarity] || item.rarity;

            elements.resultCard.className = `lottery-result-card lottery-result-card--${item.rarity} is-revealed`;
            if (elements.resultPlaceholder) elements.resultPlaceholder.hidden = true;
            if (elements.resultBody) elements.resultBody.hidden = false;

            if (elements.resultMedia) {
                elements.resultMedia.innerHTML = `<div class="theme-swatch theme-swatch--${escapeHtml(slug)}" aria-hidden="true"></div>`;
            }
            if (elements.resultName) {
                elements.resultName.textContent = item.name || '';
            }
            if (elements.resultRarity) {
                elements.resultRarity.className = `rarity-badge rarity-${item.rarity}`;
                elements.resultRarity.textContent = rarityText;
            }
            if (elements.resultType) {
                elements.resultType.textContent = config.typeLabel;
            }
            if (elements.resultStatus) {
                elements.resultStatus.textContent = data.is_duplicate ? config.duplicateLabel : config.newLabel;
            }
            if (elements.resultQty) {
                elements.resultQty.textContent = `${config.qtyLabel}: ${data.quantity}`;
            }
            if (elements.resultEquipBtn) {
                elements.resultEquipBtn.disabled = false;
                elements.resultEquipBtn.textContent = config.activateLabel;
            }
        }

        async function executeForm(form) {
            const card = form.closest('[data-contract-card]');
            const sourceRarity = card ? card.dataset.sourceRarity : '';
            const targetRarity = card ? card.dataset.targetRarity : '';
            const sourceLabel = config.rarityLabels[sourceRarity] || sourceRarity;
            const targetLabel = config.rarityLabels[targetRarity] || targetRarity;
            const counterEl = card ? card.querySelector('[data-contract-counter]') : null;
            const requiredCount = counterEl && counterEl.textContent.includes('/')
                ? counterEl.textContent.split('/')[1].trim()
                : '10';

            const confirmText = config.confirmTemplate
                .replace('%count%', requiredCount)
                .replace('%source%', sourceLabel)
                .replace('%target%', targetLabel);

            if (!window.confirm(confirmText)) {
                return;
            }

            const submitBtn = form.querySelector('[data-contract-submit-btn]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = config.executingLabel;
            }

            try {
                const response = await fetch(config.executeUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': config.csrfToken
                    },
                    body: JSON.stringify({ rarity: sourceRarity })
                });

                const data = await response.json();
                if (!response.ok) {
                    if (submitBtn) submitBtn.disabled = false;
                    showFeedback(elements.feedback, data.error || config.errorGeneric, true);
                    return;
                }

                if (Object.prototype.hasOwnProperty.call(data, 'active_theme_css_path')) {
                    applyActiveThemeStylesheet(data.active_theme_css_path || null);
                }

                renderResult(data);
                updateContractCards(root, data.contracts, config);

                const itemName = data.item && data.item.name ? data.item.name : '';
                showFeedback(elements.feedback, config.successTemplate.replace('%name%', itemName), false);
            } catch (error) {
                if (submitBtn) submitBtn.disabled = false;
                showFeedback(elements.feedback, config.errorConnection, true);
            } finally {
                if (submitBtn) {
                    submitBtn.textContent = config.executeLabel;
                }
            }
        }

        async function activateWonItem() {
            if (!wonItemId || !elements.resultEquipBtn) return;
            const btn = elements.resultEquipBtn;
            btn.disabled = true;

            try {
                const url = config.activateUrlTemplate.replace('999999', String(wonItemId));
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': config.inventoryCsrfToken
                    }
                });

                const data = await response.json();
                if (!response.ok) {
                    btn.disabled = false;
                    showFeedback(elements.feedback, data.error || config.errorActivate, true);
                    return;
                }

                applyActiveThemeStylesheet(data.active_theme_css_path || null);
                btn.textContent = config.activeLabel;
                if (data.message) {
                    showFeedback(elements.feedback, data.message, false);
                }
            } catch (error) {
                btn.disabled = false;
                showFeedback(elements.feedback, config.errorActivate, true);
            }
        }

        return { executeForm, activateWonItem };
    }

    if (window.Stimulus && window.Stimulus.Application && window.Stimulus.Controller) {
        const { Application, Controller } = window.Stimulus;

        class ContractsController extends Controller {
            static targets = [
                'feedback',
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
                'grid'
            ];

            connect() {
                this.logic = createContractsLogic(this.element, {
                    feedback: this.hasFeedbackTarget ? this.feedbackTarget : null,
                    resultCard: this.hasResultCardTarget ? this.resultCardTarget : null,
                    resultPlaceholder: this.hasResultPlaceholderTarget ? this.resultPlaceholderTarget : null,
                    resultBody: this.hasResultBodyTarget ? this.resultBodyTarget : null,
                    resultMedia: this.hasResultMediaTarget ? this.resultMediaTarget : null,
                    resultName: this.hasResultNameTarget ? this.resultNameTarget : null,
                    resultRarity: this.hasResultRarityTarget ? this.resultRarityTarget : null,
                    resultType: this.hasResultTypeTarget ? this.resultTypeTarget : null,
                    resultStatus: this.hasResultStatusTarget ? this.resultStatusTarget : null,
                    resultQty: this.hasResultQtyTarget ? this.resultQtyTarget : null,
                    resultEquipBtn: this.hasResultEquipBtnTarget ? this.resultEquipBtnTarget : null
                });
            }

            execute(event) {
                event.preventDefault();
                this.logic.executeForm(event.currentTarget);
            }

            activateWonItem() {
                this.logic.activateWonItem();
            }
        }

        const application = Application.start();
        application.register('contracts', ContractsController);
        return;
    }

    document.addEventListener('DOMContentLoaded', () => {
        const root = document.querySelector('[data-controller="contracts"]');
        if (!root) return;
        const q = (name) => root.querySelector(`[data-contracts-target="${name}"]`);
        const logic = createContractsLogic(root, {
            feedback: q('feedback'),
            resultCard: q('resultCard'),
            resultPlaceholder: q('resultPlaceholder'),
            resultBody: q('resultBody'),
            resultMedia: q('resultMedia'),
            resultName: q('resultName'),
            resultRarity: q('resultRarity'),
            resultType: q('resultType'),
            resultStatus: q('resultStatus'),
            resultQty: q('resultQty'),
            resultEquipBtn: q('resultEquipBtn')
        });

        root.querySelectorAll('[data-contract-form]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                logic.executeForm(form);
            });
        });

        const equipBtn = q('resultEquipBtn');
        if (equipBtn) {
            equipBtn.addEventListener('click', () => logic.activateWonItem());
        }
    });
})();

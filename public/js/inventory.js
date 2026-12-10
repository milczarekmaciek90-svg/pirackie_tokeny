(() => {
    const DEFAULT_CHARACTER_IMAGE = '/assets/characters/tung_sahur_sun.jpeg';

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

    function updateCardsForType(root, type, activeId, labels) {
        const cards = root.querySelectorAll(`[data-inventory-card][data-item-type="${type}"]`);
        cards.forEach((card) => {
            const isCardActive = activeId !== null && Number(card.dataset.itemId) === Number(activeId);
            card.classList.toggle('is-active', isCardActive);

            const badge = card.querySelector('[data-active-badge]');
            if (badge) {
                badge.hidden = !isCardActive;
            }

            const form = card.querySelector('[data-inventory-item-form]');
            const btn = card.querySelector('[data-inventory-toggle-btn]');
            if (form) {
                form.action = isCardActive ? card.dataset.deactivateUrl : card.dataset.activateUrl;
            }
            if (btn) {
                btn.textContent = isCardActive ? labels.deactivate : labels.activate;
                btn.classList.toggle('btn-primary', !isCardActive);
            }
        });
    }

    function updateSummary(root, data, labels) {
        const activeTheme = data.active_theme || null;
        const activeCharacter = data.active_character || null;

        const charImg = root.querySelector('[data-inventory-target="activeCharacterImage"]');
        const charName = root.querySelector('[data-inventory-target="activeCharacterName"]');
        const charMeta = root.querySelector('[data-inventory-target="activeCharacterMeta"]');
        const charResetForm = root.querySelector('[data-inventory-reset-form="postac"]');

        if (activeCharacter && charImg && charName) {
            charImg.src = activeCharacter.preview || DEFAULT_CHARACTER_IMAGE;
            charImg.alt = activeCharacter.name || labels.defaultCharacter;
            const isDefaultChar = Boolean(activeCharacter.is_default || activeCharacter.id === null);
            charName.textContent = isDefaultChar ? labels.defaultCharacter : activeCharacter.name;
            if (charResetForm) {
                charResetForm.hidden = isDefaultChar;
            }
            if (charMeta) {
                const activeCard = !isDefaultChar
                    ? root.querySelector(`[data-inventory-card][data-item-id="${activeCharacter.id}"]`)
                    : null;
                charMeta.textContent = activeCard ? (activeCard.dataset.itemRarity || '') : '';
            }
        }

        const themeSwatch = root.querySelector('[data-inventory-target="activeThemeSwatch"]');
        const themeName = root.querySelector('[data-inventory-target="activeThemeName"]');
        const themeMeta = root.querySelector('[data-inventory-target="activeThemeMeta"]');
        const themeResetForm = root.querySelector('[data-inventory-reset-form="motyw"]');

        if (themeSwatch && themeName) {
            const themeSlug = activeTheme && activeTheme.slug ? activeTheme.slug : 'default';
            themeSwatch.className = `theme-swatch theme-swatch--compact theme-swatch--${themeSlug}`;
            themeName.textContent = activeTheme ? activeTheme.name : labels.defaultTheme;
            if (themeResetForm) {
                themeResetForm.hidden = !activeTheme;
            }
            if (themeMeta) {
                const activeCard = activeTheme
                    ? root.querySelector(`[data-inventory-card][data-item-id="${activeTheme.id}"]`)
                    : null;
                themeMeta.textContent = activeCard ? (activeCard.dataset.itemRarity || '') : '';
            }
        }
    }

    function showFeedback(feedbackEl, message, isError) {
        if (!feedbackEl) return;
        feedbackEl.className = `alert ${isError ? 'alert-error' : 'alert-success'}`;
        feedbackEl.textContent = message;
        feedbackEl.hidden = false;
    }

    async function handleInventorySubmit(event, root, labels, feedbackEl) {
        event.preventDefault();
        const form = event.currentTarget;
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
        }

        const csrfToken = root.dataset.inventoryCsrfValue || '';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken
                }
            });
            const data = await response.json();

            if (!response.ok) {
                showFeedback(feedbackEl, data.error || labels.errorGeneric, true);
                return;
            }

            applyActiveThemeStylesheet(data.active_theme_css_path || null);

            const activeThemeId = data.active_theme ? data.active_theme.id : null;
            const activeCharId = data.active_character && !data.active_character.is_default
                ? data.active_character.id
                : null;

            updateCardsForType(root, 'motyw', activeThemeId, labels);
            updateCardsForType(root, 'postac', activeCharId, labels);
            updateSummary(root, data, labels);

            if (data.message) {
                showFeedback(feedbackEl, data.message, false);
            }
        } catch (error) {
            showFeedback(feedbackEl, labels.errorGeneric, true);
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
            }
        }
    }

    function getLabels(root) {
        return {
            activate: root.dataset.inventoryLabelActivateValue || 'Aktywuj',
            active: root.dataset.inventoryLabelActiveValue || 'Aktywny',
            deactivate: root.dataset.inventoryLabelDeactivateValue || 'Dezaktywuj',
            defaultCharacter: root.dataset.inventoryLabelDefaultCharacterValue || 'Tung Tung Tung Sahur (domyślna)',
            defaultTheme: root.dataset.inventoryLabelDefaultThemeValue || 'Domyślny motyw PirackieTokeny',
            errorGeneric: root.dataset.inventoryLabelErrorValue || 'Nie udało się zaktualizować ekwipunku.'
        };
    }

    if (window.Stimulus && window.Stimulus.Application && window.Stimulus.Controller) {
        const { Application, Controller } = window.Stimulus;

        class InventoryController extends Controller {
            static targets = [
                'feedback',
                'activeCharacterImage',
                'activeCharacterName',
                'activeCharacterMeta',
                'activeThemeSwatch',
                'activeThemeName',
                'activeThemeMeta'
            ];

            submitAction(event) {
                const feedbackEl = this.hasFeedbackTarget ? this.feedbackTarget : null;
                handleInventorySubmit(event, this.element, getLabels(this.element), feedbackEl);
            }
        }

        const application = Application.start();
        application.register('inventory', InventoryController);
        return;
    }

    document.addEventListener('DOMContentLoaded', () => {
        const root = document.querySelector('[data-controller="inventory"]');
        if (!root) return;
        const labels = getLabels(root);
        const feedbackEl = root.querySelector('[data-inventory-target="feedback"]');

        root.querySelectorAll('form[data-action*="inventory#submitAction"]').forEach((form) => {
            form.addEventListener('submit', (event) => handleInventorySubmit(event, root, labels, feedbackEl));
        });
    });
})();

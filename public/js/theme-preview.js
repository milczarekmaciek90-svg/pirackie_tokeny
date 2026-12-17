(() => {
    function applyStylesheet(cssPath) {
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

    function showFeedback(feedbackEl, message, isError) {
        if (!feedbackEl) return;
        feedbackEl.className = `alert ${isError ? 'alert-error' : 'alert-success'}`;
        feedbackEl.textContent = message;
        feedbackEl.hidden = false;
    }

    function syncActiveCards(root, activeId) {
        root.querySelectorAll('[data-theme-card]').forEach((card) => {
            const isDefault = card.dataset.themeDefault === 'true';
            const isActive = isDefault
                ? activeId === null
                : activeId !== null && Number(card.dataset.themeId) === Number(activeId);

            card.classList.toggle('is-active', isActive);
            const activeBadge = card.querySelector('[data-theme-active-badge]');
            if (activeBadge) activeBadge.hidden = !isActive;

            const activateBtn = card.querySelector('[data-theme-activate-btn]');
            if (activateBtn) activateBtn.hidden = isActive;

            const defaultBtn = card.querySelector('[data-theme-default-activate-btn]');
            if (defaultBtn) defaultBtn.hidden = isActive;
        });
    }

    function clearPreviewMarks(root) {
        root.querySelectorAll('[data-theme-card].is-previewing').forEach((card) => {
            card.classList.remove('is-previewing');
        });
    }

    function createPreviewLogic(root, elements) {
        let savedCss = root.dataset.themePreviewSavedCssValue || '';
        const csrfToken = root.dataset.themePreviewCsrfValue || '';
        const activateTemplate = root.dataset.themePreviewActivateUrlValue || '';
        const deactivateUrl = root.dataset.themePreviewDeactivateUrlValue || '';
        const errorGeneric = root.dataset.themePreviewErrorValue || 'Nie udało się zaktualizować motywu.';

        function previewCard(card) {
            if (!card) return;
            const cssPath = card.dataset.themeCss || '';
            const name = card.dataset.themeName || '';

            clearPreviewMarks(root);
            card.classList.add('is-previewing');
            applyStylesheet(cssPath);

            if (elements.banner && elements.bannerName) {
                elements.bannerName.textContent = name;
                elements.banner.hidden = false;
            }
        }

        function resetPreview() {
            clearPreviewMarks(root);
            applyStylesheet(savedCss);
            if (elements.banner) {
                elements.banner.hidden = true;
            }
        }

        async function sendActivate(url, buttonEl) {
            if (!url) return;
            if (buttonEl) buttonEl.disabled = true;

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken
                    }
                });
                const data = await res.json();
                if (!res.ok) {
                    showFeedback(elements.feedback, data.error || errorGeneric, true);
                    return;
                }

                savedCss = data.active_theme_css_path || '';
                applyStylesheet(savedCss);
                clearPreviewMarks(root);
                if (elements.banner) elements.banner.hidden = true;

                const activeId = data.active_theme ? data.active_theme.id : null;
                syncActiveCards(root, activeId);
                if (data.message) {
                    showFeedback(elements.feedback, data.message, false);
                }
            } catch (err) {
                showFeedback(elements.feedback, errorGeneric, true);
            } finally {
                if (buttonEl) buttonEl.disabled = false;
            }
        }

        function activate(buttonEl) {
            const card = buttonEl ? buttonEl.closest('[data-theme-card]') : null;
            if (!card || !card.dataset.themeId) return;
            const url = activateTemplate.replace('999999', String(card.dataset.themeId));
            sendActivate(url, buttonEl);
        }

        function activateDefault(buttonEl) {
            sendActivate(deactivateUrl, buttonEl);
        }

        return { previewCard, resetPreview, activate, activateDefault };
    }

    if (window.Stimulus && window.Stimulus.Application && window.Stimulus.Controller) {
        const { Application, Controller } = window.Stimulus;

        class ThemePreviewController extends Controller {
            static targets = ['banner', 'bannerName', 'feedback'];

            connect() {
                this.logic = createPreviewLogic(this.element, {
                    banner: this.hasBannerTarget ? this.bannerTarget : null,
                    bannerName: this.hasBannerNameTarget ? this.bannerNameTarget : null,
                    feedback: this.hasFeedbackTarget ? this.feedbackTarget : null
                });
            }

            preview(event) {
                this.logic.previewCard(event.currentTarget.closest('[data-theme-card]'));
            }

            resetPreview() {
                this.logic.resetPreview();
            }

            activate(event) {
                this.logic.activate(event.currentTarget);
            }

            activateDefault(event) {
                this.logic.activateDefault(event.currentTarget);
            }
        }

        const application = Application.start();
        application.register('theme-preview', ThemePreviewController);
        return;
    }

    document.addEventListener('DOMContentLoaded', () => {
        const root = document.querySelector('[data-controller="theme-preview"]');
        if (!root) return;
        const q = (name) => root.querySelector(`[data-theme-preview-target="${name}"]`);
        const logic = createPreviewLogic(root, {
            banner: q('banner'),
            bannerName: q('bannerName'),
            feedback: q('feedback')
        });

        root.querySelectorAll('[data-theme-preview-btn]').forEach((btn) => {
            btn.addEventListener('click', () => logic.previewCard(btn.closest('[data-theme-card]')));
        });
        root.querySelectorAll('[data-theme-activate-btn]').forEach((btn) => {
            btn.addEventListener('click', () => logic.activate(btn));
        });
        root.querySelectorAll('[data-theme-default-activate-btn]').forEach((btn) => {
            btn.addEventListener('click', () => logic.activateDefault(btn));
        });
        const resetBtn = root.querySelector('[data-action*="theme-preview#resetPreview"]');
        if (resetBtn) {
            resetBtn.addEventListener('click', () => logic.resetPreview());
        }
    });
})();

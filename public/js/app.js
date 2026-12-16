(() => {
    const MIN_QUERY_LENGTH = 3;

    function normalizeText(value) {
        return String(value || '')
            .trim()
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/ł/g, 'l');
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function readLabels(root) {
        const d = root.dataset;
        return {
            station: d.citySearchStationValue || 'Stacja',
            humidity: d.citySearchHumidityValue || 'Wilgotność',
            wind: d.citySearchWindValue || 'Wiatr',
            pressure: d.citySearchPressureValue || 'Ciśnienie',
            minMax: d.citySearchMinMaxValue || 'Min / Max',
            noSuggestions: d.citySearchNoSuggestionsValue || 'Brak podpowiedzi dla wpisanej frazy.',
            noDataTitle: d.citySearchNoDataTitleValue || 'Brak źródła danych',
            noDataMsg: d.citySearchNoDataMsgValue || 'Nie udało się załadować danych pogodowych.',
            emptyTitle: d.citySearchEmptyTitleValue || 'Puste pole wyszukiwania',
            emptyMsg: d.citySearchEmptyMsgValue || 'Wpisz nazwę miejscowości, aby sprawdzić prognozę.',
            shortTitle: d.citySearchShortTitleValue || 'Za krótka fraza',
            shortMsg: d.citySearchShortMsgValue || 'Wpisz co najmniej 3 znaki nazwy miejscowości.',
            emptyQuery: d.citySearchEmptyQueryValue || 'Nie znaleziono miejscowości ani prognozy dla frazy %query%.'
        };
    }

    function getCities() {
        return Array.isArray(window.WEATHER_DATA) ? window.WEATHER_DATA : [];
    }

    function findMatchingCities(query) {
        const normalized = normalizeText(query);
        if (normalized.length < MIN_QUERY_LENGTH) {
            return [];
        }
        return getCities().filter((city) => {
            const nameNorm = normalizeText(city.name);
            const slugNorm = normalizeText(city.slug);
            return nameNorm.includes(normalized) || slugNorm.includes(normalized);
        });
    }

    function findBestCity(query) {
        const normalized = normalizeText(query);
        const cities = getCities();
        const exact = cities.find(
            (city) => normalizeText(city.name) === normalized || normalizeText(city.slug) === normalized
        );
        if (exact) {
            return exact;
        }
        return findMatchingCities(query)[0] || null;
    }

    function renderQuickChips(container, onSelect) {
        container.innerHTML = '';
        getCities().forEach((city) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'city-chip';
            btn.dataset.citySlug = city.slug;
            btn.textContent = city.name;
            btn.addEventListener('click', () => onSelect(city));
            container.appendChild(btn);
        });
    }

    function highlightActiveChip(container, slug) {
        container.querySelectorAll('.city-chip').forEach((chip) => {
            chip.classList.toggle('is-active', chip.dataset.citySlug === slug);
        });
    }

    function getWeatherVisual(weatherCode) {
        const defaultVisuals = {
            sun: '/assets/characters/tung_sahur_sun.jpeg',
            partly_cloudy: '/assets/characters/tung_sahur_clouds.jpeg',
            clouds: '/assets/characters/tung_sahur_clouds.jpeg',
            rain: '/assets/characters/tung_sahur_rain.jpeg',
            storm: '/assets/characters/tung_sahur_storm.jpeg',
            snow: '/assets/characters/tung_sahur_snow.jpeg',
            fog: '/assets/characters/tung_sahur_fog.jpeg'
        };

        const activeVisuals = window.ACTIVE_CHARACTER && window.ACTIVE_CHARACTER.visuals
            ? window.ACTIVE_CHARACTER.visuals
            : defaultVisuals;

        return activeVisuals[weatherCode] || activeVisuals.clouds || defaultVisuals[weatherCode] || defaultVisuals.clouds;
    }

    function renderCityForecast(targets, city, labels) {
        targets.cityName.textContent = `${city.name}, ${city.country}`;
        targets.stationInfo.textContent = `${labels.station}: ${city.station}`;

        const current = city.intervals[0] || city.daily[0];
        const characterImage = document.querySelector('#weather-character');
        const characterNameEl = document.querySelector('#weather-character-name');
        const characterQuoteEl = document.querySelector('#weather-character-quote');
        if (characterImage && current) {
            characterImage.src = getWeatherVisual(current.weatherCode);
            const activeName = window.ACTIVE_CHARACTER && window.ACTIVE_CHARACTER.name
                ? window.ACTIVE_CHARACTER.name
                : 'Tung Tung Tung Sahur';
            characterImage.alt = `${activeName} — ${current.condition}`;
            if (characterNameEl) {
                characterNameEl.textContent = activeName;
            }
        }
        if (characterQuoteEl && current) {
            const quotes = window.WEATHER_QUOTES || {};
            characterQuoteEl.textContent = quotes[current.weatherCode] || quotes.clouds || '';
        }

        targets.currentTemp.textContent = current ? `${current.tempC.toFixed(1)} °C` : '—';
        targets.currentCondition.textContent = current ? current.condition : '—';
        if (targets.currentHumidity) {
            targets.currentHumidity.textContent = current ? `${current.humidity}%` : '—';
        }
        if (targets.currentWind) {
            targets.currentWind.textContent = current ? `${current.windKmh} km/h` : '—';
        }
        if (targets.currentPressure) {
            targets.currentPressure.textContent = current ? `${current.pressureHpa} hPa` : '—';
        }

        targets.dailyContainer.innerHTML = city.daily
            .map(
                (day) => `
                <article class="daily-tile">
                    <div class="daily-date">${escapeHtml(day.date)}</div>
                    <div class="muted">${escapeHtml(day.condition)}</div>
                    <div class="daily-temp">${day.tempC.toFixed(1)} °C</div>
                    <div class="muted">${escapeHtml(labels.minMax)}: ${day.minC.toFixed(1)}° / ${day.maxC.toFixed(1)}°C</div>
                    <div class="muted">${escapeHtml(labels.humidity)}: ${day.humidity}%</div>
                    <div class="muted">${escapeHtml(labels.wind)}: ${day.windKmh} km/h</div>
                    <div class="muted">${escapeHtml(labels.pressure)}: ${day.pressureHpa} hPa</div>
                </article>`
            )
            .join('');

        targets.intervalsBody.innerHTML = city.intervals
            .map(
                (slot) => `
                <tr>
                    <td>${escapeHtml(slot.date)}</td>
                    <td><strong>${escapeHtml(slot.time)}</strong></td>
                    <td>${escapeHtml(slot.condition)}</td>
                    <td>${slot.tempC.toFixed(1)} °C</td>
                    <td>${slot.humidity}%</td>
                    <td>${slot.windKmh} km/h</td>
                    <td>${slot.pressureHpa} hPa</td>
                </tr>`
            )
            .join('');
    }

    if (window.Stimulus && window.Stimulus.Application && window.Stimulus.Controller) {
        const { Application, Controller } = window.Stimulus;

        class CitySearchController extends Controller {
            static targets = [
                'input',
                'suggestions',
                'quickList',
                'errorBox',
                'errorTitle',
                'errorMessage',
                'emptyBox',
                'emptyMessage',
                'emptySuggestions',
                'forecastSection',
                'cityName',
                'stationInfo',
                'currentTemp',
                'currentCondition',
                'currentHumidity',
                'currentWind',
                'currentPressure',
                'dailyContainer',
                'intervalsBody'
            ];

            connect() {
                this.labels = readLabels(this.element);
                const cities = getCities();
                if (cities.length === 0) {
                    this.showError(this.labels.noDataTitle, this.labels.noDataMsg);
                    return;
                }

                renderQuickChips(this.quickListTarget, (city) => this.selectCity(city));
                this.selectCity(cities[0]);
            }

            onInput() {
                const query = this.inputTarget.value.trim();
                this.hideError();

                if (query.length < MIN_QUERY_LENGTH) {
                    this.clearSuggestions();
                    return;
                }

                const matches = findMatchingCities(query);
                this.renderSuggestions(matches);
            }

            onSubmit(event) {
                event.preventDefault();
                const query = this.inputTarget.value.trim();
                this.clearSuggestions();

                if (query.length === 0) {
                    this.showError(this.labels.emptyTitle, this.labels.emptyMsg);
                    return;
                }

                if (query.length < MIN_QUERY_LENGTH) {
                    this.showError(this.labels.shortTitle, this.labels.shortMsg);
                    return;
                }

                const city = findBestCity(query);
                if (!city) {
                    this.showEmptyState(query);
                    return;
                }

                this.selectCity(city);
            }

            renderSuggestions(matches) {
                this.suggestionsTarget.innerHTML = '';

                if (matches.length === 0) {
                    this.suggestionsTarget.innerHTML =
                        `<div class="autocomplete-empty">${escapeHtml(this.labels.noSuggestions)}</div>`;
                    this.suggestionsTarget.hidden = false;
                    return;
                }

                matches.forEach((city) => {
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'autocomplete-item';
                    item.innerHTML = `<span>${escapeHtml(city.name)}</span><span class="muted">${escapeHtml(city.country)}</span>`;
                    item.addEventListener('click', () => this.selectCity(city));
                    this.suggestionsTarget.appendChild(item);
                });

                this.suggestionsTarget.hidden = false;
            }

            selectCity(city) {
                this.inputTarget.value = city.name;
                this.clearSuggestions();
                this.hideError();
                this.hideEmptyState();
                highlightActiveChip(this.quickListTarget, city.slug);

                renderCityForecast(
                    {
                        cityName: this.cityNameTarget,
                        stationInfo: this.stationInfoTarget,
                        currentTemp: this.currentTempTarget,
                        currentCondition: this.currentConditionTarget,
                        currentHumidity: this.hasCurrentHumidityTarget ? this.currentHumidityTarget : null,
                        currentWind: this.hasCurrentWindTarget ? this.currentWindTarget : null,
                        currentPressure: this.hasCurrentPressureTarget ? this.currentPressureTarget : null,
                        dailyContainer: this.dailyContainerTarget,
                        intervalsBody: this.intervalsBodyTarget
                    },
                    city,
                    this.labels
                );

                this.forecastSectionTarget.hidden = false;
                this.forecastSectionTarget.dispatchEvent(new CustomEvent('forecast:reset'));
            }

            clearSuggestions() {
                this.suggestionsTarget.innerHTML = '';
                this.suggestionsTarget.hidden = true;
            }

            showError(title, message) {
                this.hideEmptyState();
                this.errorTitleTarget.textContent = title;
                this.errorMessageTarget.textContent = message;
                this.errorBoxTarget.hidden = false;
            }

            hideError() {
                this.errorBoxTarget.hidden = true;
            }

            showEmptyState(query) {
                this.hideError();
                this.forecastSectionTarget.hidden = true;
                this.emptyMessageTarget.textContent = this.labels.emptyQuery.replace('%query%', query);
                renderQuickChips(this.emptySuggestionsTarget, (city) => this.selectCity(city));
                this.emptyBoxTarget.hidden = false;
            }

            hideEmptyState() {
                this.emptyBoxTarget.hidden = true;
            }
        }

        class ForecastToggleController extends Controller {
            static targets = ['dailyBtn', 'intervalsBtn', 'dailyPanel', 'intervalsPanel'];

            connect() {
                this.onReset = () => this.showDaily();
                this.element.addEventListener('forecast:reset', this.onReset);
                this.showDaily();
            }

            disconnect() {
                this.element.removeEventListener('forecast:reset', this.onReset);
            }

            showDaily() {
                this.dailyPanelTarget.hidden = false;
                this.intervalsPanelTarget.hidden = true;
                this.dailyBtnTarget.classList.add('is-active');
                this.dailyBtnTarget.setAttribute('aria-selected', 'true');
                this.intervalsBtnTarget.classList.remove('is-active');
                this.intervalsBtnTarget.setAttribute('aria-selected', 'false');
            }

            showIntervals() {
                this.dailyPanelTarget.hidden = true;
                this.intervalsPanelTarget.hidden = false;
                this.dailyBtnTarget.classList.remove('is-active');
                this.dailyBtnTarget.setAttribute('aria-selected', 'false');
                this.intervalsBtnTarget.classList.add('is-active');
                this.intervalsBtnTarget.setAttribute('aria-selected', 'true');
            }
        }

        const application = Application.start();
        application.register('city-search', CitySearchController);
        application.register('forecast-toggle', ForecastToggleController);
        return;
    }

    document.addEventListener('DOMContentLoaded', () => {
        const root = document.querySelector('[data-controller="city-search"]');
        if (!root) return;
        const labels = readLabels(root);
        const q = (name) => root.querySelector(`[data-city-search-target="${name}"]`);
        const f = (name) => root.querySelector(`[data-forecast-toggle-target="${name}"]`);

        const setTab = (mode) => {
            const isDaily = mode === 'daily';
            f('dailyPanel').hidden = !isDaily;
            f('intervalsPanel').hidden = isDaily;
            f('dailyBtn').classList.toggle('is-active', isDaily);
            f('intervalsBtn').classList.toggle('is-active', !isDaily);
        };

        const selectCity = (city) => {
            q('input').value = city.name;
            q('suggestions').hidden = true;
            q('errorBox').hidden = true;
            q('emptyBox').hidden = true;
            highlightActiveChip(q('quickList'), city.slug);
            renderCityForecast(
                {
                    cityName: q('cityName'),
                    stationInfo: q('stationInfo'),
                    currentTemp: q('currentTemp'),
                    currentCondition: q('currentCondition'),
                    currentHumidity: q('currentHumidity'),
                    currentWind: q('currentWind'),
                    currentPressure: q('currentPressure'),
                    dailyContainer: q('dailyContainer'),
                    intervalsBody: q('intervalsBody')
                },
                city,
                labels
            );
            q('forecastSection').hidden = false;
            setTab('daily');
        };

        f('dailyBtn').addEventListener('click', () => setTab('daily'));
        f('intervalsBtn').addEventListener('click', () => setTab('intervals'));
        renderQuickChips(q('quickList'), selectCity);

        q('input').addEventListener('input', () => {
            const val = q('input').value.trim();
            q('errorBox').hidden = true;
            if (val.length < MIN_QUERY_LENGTH) {
                q('suggestions').hidden = true;
                return;
            }
            const matches = findMatchingCities(val);
            q('suggestions').innerHTML = matches.length
                ? ''
                : `<div class="autocomplete-empty">${escapeHtml(labels.noSuggestions)}</div>`;
            matches.forEach((city) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'autocomplete-item';
                btn.textContent = `${city.name} (${city.country})`;
                btn.addEventListener('click', () => selectCity(city));
                q('suggestions').appendChild(btn);
            });
            q('suggestions').hidden = false;
        });

        root.querySelector('form').addEventListener('submit', (e) => {
            e.preventDefault();
            const val = q('input').value.trim();
            q('suggestions').hidden = true;
            if (val.length < MIN_QUERY_LENGTH) {
                q('emptyBox').hidden = true;
                q('errorTitle').textContent = val.length === 0 ? labels.emptyTitle : labels.shortTitle;
                q('errorMessage').textContent = val.length === 0 ? labels.emptyMsg : labels.shortMsg;
                q('errorBox').hidden = false;
                return;
            }
            const city = findBestCity(val);
            if (!city) {
                q('errorBox').hidden = true;
                q('forecastSection').hidden = true;
                q('emptyMessage').textContent = labels.emptyQuery.replace('%query%', val);
                renderQuickChips(q('emptySuggestions'), selectCity);
                q('emptyBox').hidden = false;
                return;
            }
            selectCity(city);
        });

        const cities = getCities();
        if (cities.length > 0) selectCity(cities[0]);
    });
})();

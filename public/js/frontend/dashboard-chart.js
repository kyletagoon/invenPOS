(function () {
    const script = document.currentScript;
    const form = document.getElementById('salesOverviewForm');
    if (!form || form.dataset.chartInitialized) return;
    form.dataset.chartInitialized = 'true';

    const period = document.getElementById('salesPeriod');
    const from = document.getElementById('salesFrom');
    const to = document.getElementById('salesTo');
    const error = document.getElementById('salesError');
    const apply = document.getElementById('salesApply');
    const canvas = document.getElementById('weekChart');
    const money = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP'});
    let settings, overview, chart = null, libraryRequest = null;
    let activeRequest = null, version = 0;

    function showError(message) {
        error.textContent = message;
        error.classList.remove('d-none');
    }

    function toggleDates() {
        const custom = period.value === 'custom';
        document.getElementById('salesCustomDates').classList.toggle('d-none', !custom);
        from.disabled = to.disabled = !custom;
        to.min = from.value;
        window.InvenControls?.refresh();
    }

    // Filters must remain usable even if the chart library fails to load.
    period.addEventListener('change', () => {
        toggleDates();
        if (period.value !== 'custom') form.requestSubmit();
    });
    from.addEventListener('change', () => { to.min = from.value; });
    toggleDates();
    window.addEventListener('pageshow', toggleDates);

    try {
        settings = JSON.parse(script.previousElementSibling.textContent);
        overview = settings.overview;
        if (!overview || !Array.isArray(overview.labels) || !Array.isArray(overview.totals)) {
            throw new Error('Invalid chart settings');
        }
    } catch (_) {
        showError('The sales overview could not start. Refresh the page or contact an administrator.');
        return;
    }

    function loadChartLibrary() {
        if (typeof window.Chart === 'function') return Promise.resolve();
        if (libraryRequest) return libraryRequest;
        libraryRequest = new Promise((resolve, reject) => {
            const library = document.createElement('script');
            library.src = new URL('../../vendor/chartjs/4.4.3/chart.umd.js', script.src).href;
            library.onload = () => {
                if (typeof window.Chart === 'function') resolve();
                else { library.remove(); reject(new Error('Chart library unavailable')); }
            };
            library.onerror = () => { library.remove(); reject(new Error('Chart library unavailable')); };
            document.head.appendChild(library);
        }).catch(exception => {
            libraryRequest = null;
            throw exception;
        });
        return libraryRequest;
    }

    async function drawChart() {
        try {
            await loadChartLibrary();
            if (chart) {
                chart.data.labels = overview.labels;
                chart.data.datasets[0].data = overview.totals;
                chart.update();
                return;
            }
            chart = new window.Chart(canvas, {
                type: 'line',
                data: {
                    labels: overview.labels,
                    datasets: [{label: 'Sales', data: overview.totals, borderColor: '#B5483F', backgroundColor: 'rgba(181,72,63,.15)', borderWidth: 2, fill: true, tension: .25, pointRadius: 3, pointHoverRadius: 5}],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: {duration: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 200},
                    plugins: {
                        legend: {display: false},
                        tooltip: {callbacks: {
                            title: items => (overview.full_labels || overview.labels)[items[0].dataIndex],
                            label: item => 'Sales: ' + money.format(item.parsed.y),
                        }},
                    },
                    scales: {
                        x: {ticks: {maxTicksLimit: 12}},
                        y: {beginAtZero: true, ticks: {callback: value => money.format(value)}},
                    },
                },
            });
            if (typeof window.applyFrontendChartTheme === 'function') {
                window.applyFrontendChartTheme(chart);
            }
        } catch (_) {
            showError('The sales chart could not load. Refresh the page or contact an administrator.');
        }
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        activeRequest?.abort();
        activeRequest = new AbortController();
        const requestVersion = ++version;
        const filters = new URLSearchParams(new FormData(form));
        const query = new URLSearchParams(filters);
        query.set('sales_chart', '1');
        const url = new URL(settings.url, window.location.href);
        url.search = query.toString();
        apply.disabled = true;
        error.classList.add('d-none');
        document.getElementById('salesLoading').classList.remove('d-none');
        canvas.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, {
                headers: {Accept: 'application/json'},
                signal: activeRequest.signal,
                cache: 'no-store',
            });
            const result = await response.json();
            if (requestVersion !== version) return;
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Could not update sales overview.');
            if (!Array.isArray(result.labels) || !Array.isArray(result.totals)) throw new Error('The sales overview response was incomplete. Please refresh the page.');
            overview = result;
            if (period.value !== 'custom') {
                from.value = overview.from;
                to.value = overview.to;
                to.min = from.value;
            }
            document.getElementById('salesTotal').textContent = money.format(overview.sum);
            document.getElementById('salesRange').textContent = overview.range_label;
            document.getElementById('salesPeriodLabel').textContent = overview.period_label;
            document.getElementById('salesEmpty').classList.toggle('d-none', Number(overview.sum) !== 0);
            canvas.setAttribute('aria-label', 'Sales revenue for ' + overview.period_label + ': ' + money.format(overview.sum));
            const pageUrl = new URL(window.location.href);
            ['sales_period', 'sales_from', 'sales_to', 'sales_chart'].forEach(key => pageUrl.searchParams.delete(key));
            filters.forEach((value, key) => pageUrl.searchParams.set(key, value));
            window.history.replaceState(window.history.state, '', pageUrl);
            await drawChart();
        } catch (exception) {
            if (exception.name !== 'AbortError' && requestVersion === version) {
                showError(exception.message || 'Could not update sales overview. Please try again.');
            }
        } finally {
            if (requestVersion === version) {
                apply.disabled = false;
                document.getElementById('salesLoading').classList.add('d-none');
                canvas.removeAttribute('aria-busy');
            }
        }
    });

    drawChart();
})();

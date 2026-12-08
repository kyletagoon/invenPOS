const frontend_reports_chart = JSON.parse(document.currentScript.previousElementSibling.textContent);
const reportsCurrency = new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

    const reportsChart = new Chart(document.getElementById('rangeChart'), {
        type: 'line',
        data: {
            // FIX APPLIED HERE: Sorting by date so it reads Left (oldest) to Right (newest)
            labels: frontend_reports_chart.labels,
            datasets: [{
                label: 'Sales',
                data: frontend_reports_chart.totals,
                borderColor: '#B5483F',
                backgroundColor: 'rgba(181,72,63,0.15)',
                fill: true,
                tension: 0.3,
            }],
        },
        options: {
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: item => 'Sales: ' + reportsCurrency.format(item.parsed.y),
                    },
                },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: value => reportsCurrency.format(value),
                    },
                },
            },
        },
    });
    window.applyFrontendChartTheme(reportsChart);

    window.addEventListener('DOMContentLoaded', () => {
        const KEY = 'reportsTab';
        let want = location.hash.replace('#', '');
        if (!want) { try { want = sessionStorage.getItem(KEY) || ''; } catch (e) {} }
        if (want) {
            const btn = document.querySelector('[data-bs-target="#' + want + '"]');
            if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
        }
        document.querySelectorAll('[data-bs-toggle="tab"]').forEach(b => {
            b.addEventListener('shown.bs.tab', e => {
                try { sessionStorage.setItem(KEY, e.target.dataset.bsTarget.slice(1)); } catch (err) {}
            });
        });
    });

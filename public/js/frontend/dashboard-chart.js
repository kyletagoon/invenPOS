const frontend_dashboard_chart = JSON.parse(document.currentScript.previousElementSibling.textContent);

    const dashboardChart = new Chart(document.getElementById('weekChart'), {
        type: 'line',
        data: {
            labels: frontend_dashboard_chart.labels,
            datasets: [{
                data: frontend_dashboard_chart.totals,
                borderColor: '#B5483F',
                backgroundColor: 'rgba(181,72,63,0.15)',
                fill: true,
                tension: 0.3,
            }],
        },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } },
    });
    window.applyFrontendChartTheme(dashboardChart);

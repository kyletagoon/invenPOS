// Keep Chart.js canvas colors in sync with the application's theme tokens.
window.applyFrontendChartTheme = function (chart) {
    const root = document.documentElement;
    function apply() {
        const styles = getComputedStyle(root);
        const color = name => styles.getPropertyValue(name).trim();
        chart.data.datasets.forEach(dataset => {
            dataset.borderColor = color('--sc-chart-line');
            dataset.backgroundColor = color('--sc-chart-fill');
            dataset.pointBorderColor = color('--sc-chart-line');
            dataset.pointBackgroundColor = color('--sc-surface');
        });
        Object.values(chart.options.scales).forEach(scale => {
            scale.ticks.color = color('--sc-muted');
            scale.grid.color = color('--sc-line');
            scale.border.color = color('--sc-line');
        });
        chart.update('none');
    }
    apply();
    new MutationObserver(apply).observe(root, {
        attributes: true, attributeFilter: ['data-bs-theme'],
    });
};

(function () {
        const $ = id => document.getElementById(id);

        function syncType() {
            const pct = $('priceType').value === 'percent_off';
            $('valueLabel').textContent = pct ? 'Percent off' : 'Price of each item';
            $('valuePre').classList.toggle('d-none', pct);
            $('valueSuf').classList.toggle('d-none', !pct);
        }
        $('priceType').addEventListener('change', syncType);
        syncType();

    })();

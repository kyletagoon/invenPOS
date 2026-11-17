const frontend_reports = JSON.parse(document.currentScript.previousElementSibling.textContent);

    (function () {
        const expected = frontend_reports.expectedDrawer;
        const input = document.getElementById('exCounted');
        const out = document.getElementById('exResult');

        input.addEventListener('input', function () {
            if (input.value === '') { out.innerHTML = ''; return; }
            const diff = Math.round((parseFloat(input.value) - expected) * 100) / 100;
            const money = n => '₱' + Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            if (Math.abs(diff) < 0.01) {
                out.innerHTML = '<span class="badge bg-success fs-6 px-3 py-2">Equal</span><div class="small text-muted mt-1">The count matches the system.</div>';
            } else if (diff < 0) {
                out.innerHTML = '<span class="badge bg-danger fs-6 px-3 py-2">Short ' + money(diff) + '</span><div class="small text-muted mt-1">There is less cash than the system expects.</div>';
            } else {
                out.innerHTML = '<span class="badge bg-warning text-dark fs-6 px-3 py-2">Over ' + money(diff) + '</span><div class="small text-muted mt-1">There is more cash than the system expects.</div>';
            }
        });

        document.getElementById('exportModal').addEventListener('shown.bs.modal', () => input.focus());
    })();

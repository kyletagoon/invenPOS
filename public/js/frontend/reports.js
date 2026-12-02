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

        const stockStep = document.getElementById('exportStockStep');
        const continueButton = document.getElementById('exportStockContinue');
        const focusStock = () => (stockStep.querySelector('input') ?? continueButton).focus();
        const form = document.getElementById('exportForm');
        const modal = document.getElementById('exportModal');
        const error = document.getElementById('exportError');
        const exportButton = form.querySelector('[type="submit"]');

        let exporting = false;

        if (stockStep) {
            const showCashStep = show => {
                stockStep.hidden = show;
                document.getElementById('exportStockActions').classList.toggle('d-none', show);
                document.getElementById('exportCashStep').classList.toggle('d-none', !show);
                document.getElementById('exportCashActions').classList.toggle('d-none', !show);
                document.getElementById('exportCountTitle').textContent = show ? 'Count the cash on hand' : 'Count actual stock';
                input.disabled = !show;
                if (show) input.focus();
                else focusStock();
            };
            const continueToCash = () => {
                if (form.reportValidity()) showCashStep(true);
            };
            continueButton.addEventListener('click', continueToCash);
            document.getElementById('exportStockBack').addEventListener('click', () => showCashStep(false));
        }

        async function downloadReport(url, options = {}) {
            if (exporting) return;
            exporting = true;
            exportButton.disabled = true;
            exportButton.textContent = 'Exporting…';
            error.classList.add('d-none');

            try {
                const response = await fetch(url, { ...options, headers: { Accept: 'application/json' } });
                if (!response.ok) {
                    const details = await response.json().catch(() => null);
                    const validationMessage = Object.values(details?.errors ?? {}).flat()[0];
                    throw new Error(validationMessage ?? 'Could not export the report. Please try again.');
                }

                const contentType = response.headers.get('Content-Type') ?? '';
                if (!contentType.includes('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')) {
                    throw new Error('The report download was unavailable. Check that you are still signed in and try again.');
                }

                const disposition = response.headers.get('Content-Disposition') ?? '';
                const filename = disposition.match(/filename="([^"]+)"|filename=([^;]+)/i);
                const objectUrl = URL.createObjectURL(await response.blob());
                const link = document.createElement('a');
                link.href = objectUrl;
                link.download = filename?.[1] || filename?.[2]?.trim() || 'Report.xlsx';
                document.body.append(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);

                if (stockStep && options.method === 'POST') {
                    document.getElementById('exportSuccess').addEventListener('hidden.bs.toast', () => window.location.reload(), { once: true });
                }
                bootstrap.Modal.getInstance(modal)?.hide();
                bootstrap.Toast.getOrCreateInstance(document.getElementById('exportSuccess'), { delay: 3000 }).show();
            } catch (failure) {
                error.textContent = failure instanceof TypeError
                    ? 'Could not download the report. Check your connection and try again.'
                    : failure.message;
                error.classList.remove('d-none');
            } finally {
                exporting = false;
                exportButton.disabled = false;
                exportButton.textContent = 'Export';
            }
        }

        form.addEventListener('submit', event => {
            event.preventDefault();
            if (stockStep && !stockStep.hidden) {
                continueButton.click();
                return;
            }

            downloadReport(form.action, { method: 'POST', body: new FormData(form) });
        });

        form.querySelectorAll('[data-export-without-counting]').forEach(link => {
            link.addEventListener('click', event => {
                event.preventDefault();
                downloadReport(link.href);
            });
        });

        form.querySelector('[data-skip-cash]')?.addEventListener('click', () => {
            const body = new FormData(form);
            body.delete('counted');
            body.set('skip_cash', '1');
            downloadReport(form.action, { method: 'POST', body });
        });

        modal.addEventListener('shown.bs.modal', () => {
            if (stockStep && !stockStep.hidden) focusStock();
            else input.focus();
        });
    })();

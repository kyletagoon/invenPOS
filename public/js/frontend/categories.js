const frontend_categories = JSON.parse(document.currentScript.previousElementSibling.textContent);

    const catEl = document.getElementById('catModal');

    function setCatMode(mode, action) {
        document.getElementById('catForm').action = action;
        document.getElementById('catMethod').disabled = (mode !== 'edit');
        document.getElementById('catMode').value = mode;
        document.getElementById('catAction').value = action;
        document.getElementById('catTitle').textContent = mode === 'edit' ? 'Edit category' : 'Add category';
    }

    function openCat(mode, action, name) {
        setCatMode(mode, action);
        document.getElementById('catName').value = name;
        bootstrap.Modal.getOrCreateInstance(catEl).show();
    }

    function openArchive(action, name) {
        document.getElementById('delForm').action = action;
        document.getElementById('delName').textContent = name;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('delModal')).show();
    }

    catEl.addEventListener('shown.bs.modal', () => document.getElementById('catName').focus());

    document.addEventListener('DOMContentLoaded', () => {
        if (frontend_categories.hasErrors) {
            setCatMode(frontend_categories.mode, frontend_categories.actionUrl);
            bootstrap.Modal.getOrCreateInstance(catEl).show();
        }
    });

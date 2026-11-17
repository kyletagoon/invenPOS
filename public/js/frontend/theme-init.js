const frontend_theme_init = JSON.parse(document.currentScript.previousElementSibling.textContent);

        try {
            var t = localStorage.getItem(frontend_theme_init.storageKey);
            if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-bs-theme', t);
        } catch (e) {}

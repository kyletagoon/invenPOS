/* Clear the tablet drawer and its backdrop when rotating into desktop layout. */
const desktopNavigation = window.matchMedia('(min-width: 1200px)');
desktopNavigation.addEventListener('change', ({ matches }) => {
    if (!matches) return;
    const sidebar = document.getElementById('appSidebar');
    if (sidebar) window.bootstrap?.Offcanvas.getInstance(sidebar)?.hide();
});

/* Show scrolling guidance only when the table actually exceeds its container. */
document.querySelectorAll('.sc-table-hint').forEach(hint => {
    const region = hint.nextElementSibling;
    if (!region?.classList.contains('table-responsive')) return;
    const updateHint = () => { hint.hidden = region.scrollWidth <= region.clientWidth + 1; };
    const observer = new ResizeObserver(updateHint);
    observer.observe(region);
    if (region.firstElementChild) observer.observe(region.firstElementChild);
    updateHint();
});

(function () {
    window.addEventListener('pageshow', function (e) {
        var nav = window.performance && performance.getEntriesByType
            ? performance.getEntriesByType('navigation')[0] : null;
        if (e.persisted || (nav && nav.type === 'back_forward')) {
            location.reload();
        }
    });
})();

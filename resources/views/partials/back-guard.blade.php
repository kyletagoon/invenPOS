{{-- Back / forward button: never show a saved copy of a private page.
     The browser asks the server again, so a logged-out or timed-out user lands on the login page. --}}
<script>
(function () {
    window.addEventListener('pageshow', function (e) {
        var nav = window.performance && performance.getEntriesByType
            ? performance.getEntriesByType('navigation')[0] : null;
        if (e.persisted || (nav && nav.type === 'back_forward')) {
            location.reload();
        }
    });
})();
</script>
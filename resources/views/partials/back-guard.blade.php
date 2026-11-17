{{-- Back / forward button: never show a saved copy of a private page.
     The browser asks the server again, so a logged-out or timed-out user lands on the login page. --}}
<script src="{{ asset('js/frontend/history-guard.js') }}"></script>
<link rel="stylesheet" href="{{ asset('css/frontend/partials-unsaved-warning.css') }}">
<dialog id="unsavedDialog" class="unsaved-dialog" aria-labelledby="unsavedTitle" aria-describedby="unsavedMessage">
    <h2 id="unsavedTitle">Leave this page?</h2>
    <p id="unsavedMessage"></p>
    <div class="unsaved-actions">
        <button type="button" id="unsavedStay" autofocus>Keep editing</button>
        <button type="button" id="unsavedLeave">Discard and leave</button>
    </div>
</dialog>

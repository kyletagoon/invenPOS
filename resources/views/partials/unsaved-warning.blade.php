<style>
    .unsaved-dialog {width:min(430px,calc(100vw - 32px));border:1px solid var(--bs-border-color,#ddd);border-radius:12px;padding:24px;margin:auto;max-height:calc(100vh - 32px);overflow:auto;background:var(--bs-body-bg,#fff);color:var(--bs-body-color,#212529);box-shadow:0 16px 60px rgba(0,0,0,.25);}
    .unsaved-dialog::backdrop {background:rgba(0,0,0,.55);}
    .unsaved-dialog h2 {font-size:1.25rem;font-weight:600;margin:0 0 12px;}
    .unsaved-dialog p {font-size:.95rem;line-height:1.5;margin:0 0 20px;}
    .unsaved-actions {display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;}
    .unsaved-actions button {border-radius:6px;padding:9px 14px;font-size:.9rem;cursor:pointer;}
    .unsaved-actions button:focus-visible {outline:3px solid #0d6efd;outline-offset:2px;}
    #unsavedStay {border:1px solid var(--bs-border-color,#aaa);background:var(--bs-body-bg,#fff);color:inherit;}
    #unsavedLeave {border:1px solid #b5483f;background:#b5483f;color:#fff;}
</style>
<dialog id="unsavedDialog" class="unsaved-dialog" aria-labelledby="unsavedTitle" aria-describedby="unsavedMessage">
    <h2 id="unsavedTitle">Leave this page?</h2>
    <p id="unsavedMessage"></p>
    <div class="unsaved-actions">
        <button type="button" id="unsavedStay" autofocus>Keep editing</button>
        <button type="button" id="unsavedLeave">Discard and leave</button>
    </div>
</dialog>

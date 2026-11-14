@props(['passwordId', 'confirmationId', 'rules' => null])
@php
    $rules ??= \Illuminate\Validation\Rules\Password::defaults()->appliedRules();
    $checks = ['min' => 'At least '.$rules['min'].' characters'];
    if ($rules['max']) $checks['max'] = 'No more than '.$rules['max'].' characters';
    if ($rules['mixedCase']) {
        $checks['lower'] = 'At least one lowercase letter';
        $checks['upper'] = 'At least one uppercase letter';
    } elseif ($rules['letters']) {
        $checks['letters'] = 'At least one letter';
    }
    if ($rules['numbers']) $checks['numbers'] = 'At least one number';
    if ($rules['symbols']) $checks['symbols'] = 'At least one special character (such as !, @, #, or a space)';
    $checks['match'] = 'Both password entries match';
@endphp
<div id="{{ $passwordId }}-requirements" class="password-rules" data-password-checklist
     data-password-input="{{ $passwordId }}" data-confirm-input="{{ $confirmationId }}"
     data-min="{{ $rules['min'] }}" @if($rules['max']) data-max="{{ $rules['max'] }}" @endif>
    <p class="password-rules-title">Password requirements</p>
    <ul>
        @foreach ($checks as $key => $label)
            <li data-password-rule="{{ $key }}" data-met="false">
                <span data-rule-icon aria-hidden="true">○</span>
                <span class="password-rule-state" data-rule-state>Not yet met: </span><span class="password-rule-label">{{ $label }}</span>
            </li>
        @endforeach
    </ul>
    <p class="password-rules-summary" data-password-summary role="status" aria-live="polite" aria-atomic="true">Requirements update as you type.</p>
    <noscript>Your password will be checked when you save.</noscript>
</div>
@once
<style>
    .password-rules {margin:12px 0 16px;font-size:.875rem;color:inherit;}
    .password-rules-title {font-weight:600;margin:0 0 6px;}
    .password-rules ul {list-style:none;margin:0;padding:0;}
    .password-rules li {display:flex;align-items:baseline;gap:7px;margin:4px 0;}
    .password-rule-label {min-width:0;overflow-wrap:anywhere;}
    .password-rules [data-rule-icon] {display:inline-block;min-width:1em;}
    .password-rules [data-met="true"] {color:var(--bs-success-text-emphasis,#146c43);}
    .dark .password-rules [data-met="true"] {color:#75b798;}
    .password-rules-summary {margin:6px 0 0;font-size:.8rem;opacity:.85;}
    .password-rule-state {position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}
</style>
@vite('resources/js/password-rules.js')
@endonce

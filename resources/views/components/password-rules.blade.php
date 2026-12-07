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
<link rel="stylesheet" href="{{ asset('css/frontend/components-password-rules.css') }}">
@vite('resources/js/password-rules.js')
@endonce

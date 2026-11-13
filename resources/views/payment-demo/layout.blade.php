<!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'Payment simulation') — InvenPOS Demo</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
[hidden]{display:none!important}body{background:#f5f3ef;color:#252525;font-family:system-ui,sans-serif}main{max-width:1050px;margin:auto;padding:28px 16px}.demo-banner{background:#fff1c2;border:2px solid #bb8500;border-radius:12px;padding:16px;margin-bottom:24px}.card{border:1px solid #e7e2da;border-radius:16px;box-shadow:0 5px 20px #30251b08}.amount{font-size:clamp(2.5rem,6vw,3.5rem);font-weight:750;color:#ae433c;line-height:1.2}.btn-brand{background:#ae433c;color:white}.btn-brand:hover{background:#8e352f;color:white}.reference{font:12px monospace;overflow-wrap:anywhere}.muted{color:#6c757d}.qr{width:260px;max-width:100%;border:12px solid white}.status{font-weight:700;padding:8px 16px;border-radius:30px;display:inline-block;background:#eee}.status-pending{background:#fff1c2;color:#795400}.status-succeeded{background:#d5efdd;color:#146c43}.status-failed,.status-expired,.status-cancelled{background:#f5dddd;color:#8c2525}.step{padding:12px;border-left:3px solid #ddd;margin-bottom:8px}.step.active{border-color:#ae433c;background:#fbf1ef}button:disabled{cursor:wait}.receipt{max-width:420px;margin:auto}.no-print{}@media print{.no-print{display:none!important}[hidden]{display:none!important}body{background:white}main{padding:0}.card{box-shadow:none}.demo-banner{border:3px solid black;color:black;background:white}}
</style>
</head><body><main>
<div class="d-flex justify-content-between gap-2 align-items-center mb-3 no-print"><strong>InvenPOS <span class="badge text-bg-warning">DEMO</span></strong><a href="{{ route('pos.index') }}" class="text-secondary">Back to POS</a></div>
<div class="demo-banner" role="note"><strong>SIMULATION — NO REAL MONEY</strong><div class="small">For instructor demonstrations only. No wallet is charged. No real sale, stock movement, payment, or store receipt is created.</div></div>
@yield('content')
</main>@yield('scripts')</body></html>

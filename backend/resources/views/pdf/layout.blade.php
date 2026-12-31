<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>@yield('title')</title>
<style>
    @page { margin: 40px 44px 60px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1c2430; line-height: 1.5; }
    h1 { font-size: 20px; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .muted { color: #667085; }
    .right { text-align: right; }
    .top td { vertical-align: top; padding-bottom: 22px; }
    .lines th { text-align: left; font-size: 9px; color: #667085; border-bottom: 1px solid #1c2430; padding: 7px 6px; }
    .lines td { border-bottom: 1px solid #e4e7ec; padding: 7px 6px; vertical-align: top; }
    .lines th.right, .totals td.right { text-align: right; }
    .totals { width: 46%; margin-left: 54%; margin-top: 12px; }
    .totals td { padding: 4px 6px; }
    .totals .grand td { border-top: 1px solid #1c2430; font-weight: bold; font-size: 12px; padding-top: 7px; }
    .foot { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 8px; color: #667085; }
</style>
</head>
<body>
@yield('content')
<div class="foot">{{ $organization->name }}@if ($organization->tax_number) · Tax no. {{ $organization->tax_number }}@endif</div>
</body>
</html>

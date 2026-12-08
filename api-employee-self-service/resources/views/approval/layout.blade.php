<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Approval') - Employee Self Service</title>
    <style>
        body { margin: 0; background: #F2F4F4; font-family: Arial, Helvetica, sans-serif; color: #333; }
        .card { max-width: 560px; margin: 24px auto; background: #fff; border-radius: 6px; overflow: hidden; }
        .head { background: #0E4B4B; border-bottom: 4px solid #5BA235; padding: 18px 24px; color: #fff; font-weight: bold; }
        .body { padding: 24px; line-height: 1.5; }
        h1 { margin: 0 0 12px; font-size: 20px; color: #0E4B4B; }
        table { width: 100%; border: 1px solid #E1E6E6; border-collapse: collapse; font-size: 14px; margin: 16px 0; }
        td { padding: 8px 12px; border-bottom: 1px solid #E1E6E6; vertical-align: top; }
        td:first-child { width: 35%; background: #F7F9F9; color: #0E4B4B; font-weight: bold; }
        textarea { width: 100%; box-sizing: border-box; min-height: 96px; padding: 8px; font: inherit; border: 1px solid #B8C2C2; border-radius: 4px; }
        .btn { display: inline-block; padding: 12px 28px; border: 0; border-radius: 4px; font: bold 15px Arial, sans-serif; text-decoration: none; cursor: pointer; }
        .btn-reject { background: #B3261E; color: #fff; }
        .btn-link { background: #5BA235; color: #fff; }
        .ok { color: #2E7D32; } .bad { color: #B3261E; } .error { color: #B3261E; font-size: 14px; margin: 0 0 8px; }
    </style>
</head>
<body>
<div class="card">
    <div class="head">First Resources Ltd</div>
    <div class="body">@yield('content')</div>
</div>
</body>
</html>

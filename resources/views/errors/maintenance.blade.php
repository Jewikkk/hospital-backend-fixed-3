<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Under Maintenance</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Poppins', system-ui, -apple-system, sans-serif; background: #0F172A; color: #E2E8F0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card { max-width: 520px; width: 100%; background: #1E293B; border: 1px solid #334155; border-radius: 16px; padding: 40px 36px; text-align: center; }
        .icon { width: 64px; height: 64px; border-radius: 16px; background: #0AA66A; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 28px; margin-bottom: 20px; }
        h1 { font-size: 22px; margin-bottom: 10px; }
        p { font-size: 14px; color: #94A3B8; line-height: 1.6; margin-bottom: 8px; }
        .window { display: inline-block; margin-top: 12px; font-size: 13px; color: #E2E8F0; background: #273449; border: 1px solid #334155; border-radius: 8px; padding: 8px 14px; }
        a { display: inline-block; margin-top: 20px; color: #0AA66A; font-size: 14px; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon">&#9881;</div>
        <h1>System Under Maintenance</h1>
        <p>{{ $message }}</p>
        <div><span class="window">Scheduled window: {{ $window }}</span></div>
        <br>
        <a href="{{ route('login') }}">Back to Sign In</a>
    </div>
</body>
</html>

<!doctype html>
<html lang="el">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>AltaRoam</title>
    <link rel="icon" href="{{ asset(config('altaroam.favicon')) }}" sizes="32x32">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px;
            font-family: Inter, system-ui, -apple-system, 'Segoe UI', sans-serif; color: #f7f4ef;
            background: radial-gradient(circle at 50% 0%, rgba(255,107,0,.12), transparent 45%), #06141d;
        }
        .gate { width: min(100%, 400px); padding: 36px 32px; border: 1px solid rgba(255,255,255,.12); border-radius: 22px;
            background: #0b1d2a; box-shadow: 0 35px 90px rgba(0,0,0,.45); text-align: center; }
        .gate img { width: 200px; max-width: 100%; height: auto; margin-bottom: 22px; }
        .gate p { margin: 0 0 22px; color: rgba(247,244,239,.72); font-size: 15px; line-height: 1.6; }
        .gate input { width: 100%; padding: 13px 14px; border-radius: 12px; border: 1px solid rgba(255,255,255,.16);
            background: rgba(255,255,255,.06); color: #fff; font: inherit; }
        .gate input:focus { outline: 2px solid #ff6b00; outline-offset: 1px; }
        .gate button { width: 100%; margin-top: 14px; padding: 14px 20px; border: 0; border-radius: 999px; background: #ff6b00;
            color: #fff; font: 900 14px/1 Inter, system-ui, sans-serif; letter-spacing: .04em; text-transform: uppercase; cursor: pointer; }
        .gate button:hover { background: #ff7a1a; }
        .gate .error { margin: 0 0 14px; padding: 11px 13px; border-radius: 12px; background: rgba(255,74,74,.15);
            border: 1px solid rgba(255,74,74,.35); color: #ffb4b4; font-weight: 700; font-size: 14px; }
    </style>
</head>
<body>
    <form class="gate" method="post" action="{{ route('gate.unlock') }}">
        @csrf
        <img src="{{ asset(config('altaroam.logo')) }}" alt="AltaRoam">
        <p>Η σελίδα είναι προσωρινά κλειδωμένη.<br>This site is password protected.</p>
        @error('password')<div class="error">{{ $message }}</div>@enderror
        <label for="gate-password" style="position:absolute;left:-9999px">Κωδικός / Password</label>
        <input id="gate-password" type="password" name="password" placeholder="Κωδικός / Password" autocomplete="current-password" required autofocus>
        <button type="submit">Είσοδος / Enter</button>
    </form>
</body>
</html>

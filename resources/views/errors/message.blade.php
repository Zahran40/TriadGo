{{-- No database, navbar or CDN here: this page must also work when those are the problem --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} | TriadGO</title>
    <script>document.documentElement.classList.toggle('dark', localStorage.getItem('darkMode') === 'enabled');</script>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: 'Segoe UI', Arial, sans-serif; background: #FAF9F9; color: #003355; text-align: center; }
        main { padding: 24px; max-width: 480px; }
        img { width: 88px; }
        p { line-height: 1.6; }
        a { display: inline-block; margin-top: 16px; padding: 12px 28px; border-radius: 8px; background: #186094; color: #fff; text-decoration: none; font-weight: 600; }
        html.dark body { background: #1a202c; color: #f7fafc; }
    </style>
</head>
<body>
    <main>
        <img src="/tglogo.png" alt="TriadGO">
        <h1>{{ $title }}</h1>
        <p>{{ $text }} <small>({{ $code }})</small></p>
        <a href="/">Back to Home</a>
    </main>
</body>
</html>

<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Códigos de recuperación | CliniBox</title>
    <link rel="stylesheet" href="/CLINIBOX/public/assets/css/clinibox.css?v=5">
    <style>
        body{margin:0;background:#f3f7fb;color:#183b52;font:16px system-ui,sans-serif}.recovery{width:min(650px,calc(100% - 32px));margin:8vh auto;padding:clamp(20px,5vw,40px);border:1px solid #dbe7ef;border-radius:20px;background:#fff;box-shadow:0 16px 50px #15354d12}.recovery h1{margin-top:0}.recovery li{padding:8px;font:700 1.05rem ui-monospace,monospace;letter-spacing:.08em}.recovery button{min-height:48px;padding:0 18px;border:0;border-radius:10px;background:#19759a;color:#fff;font:700 1rem system-ui,sans-serif;cursor:pointer}
    </style>
</head>
<body><main class="recovery">
    <h1>Guarda tus códigos de recuperación</h1>
    <p>Cada código sirve una sola vez si pierdes tu app autenticadora. Guarda esta lista en un lugar seguro; no volverá a mostrarse.</p>
    <ol><?php foreach ($codes as $code): ?><li><?= e($code) ?></li><?php endforeach; ?></ol>
    <form method="post" action="/CLINIBOX/public/mfa/recovery-codes">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <button type="submit">Ya guardé los códigos y continuar</button>
    </form>
</main></body></html>

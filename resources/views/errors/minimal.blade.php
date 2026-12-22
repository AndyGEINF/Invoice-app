{{--
    Página de error de toda la aplicación (404, 419, 429, 500, 503…). Laravel la
    usa en lugar de la suya. Lleva los estilos dentro: tiene que verse aunque
    falten los ficheros compilados. Los colores son los de resources/css/app.css.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; --page: #f6f7fa; --ink: #0d1c42; --soft: #59617a; --button: #22396f; --button-ink: #fff; }
        @media (prefers-color-scheme: dark) { :root { --page: #0f1218; --ink: #f1f2f6; --soft: #a5abbd; --button: #fcf1d0; --button-ink: #0d1c42; } }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: var(--page); color: var(--ink); font: 16px/1.5 system-ui, sans-serif; }
        main { padding: 24px; text-align: center; }
        h1 { margin: 0 0 4px; font-size: 22px; font-weight: 600; }
        p { margin: 0 0 24px; color: var(--soft); }
        a { display: inline-block; padding: 7px 16px; border-radius: 4px; background: var(--button); color: var(--button-ink); font-size: 14px; font-weight: 500; text-decoration: none; }
        a:focus-visible { outline: 3px solid var(--soft); outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <h1>@yield('message')</h1>
        <p>Error @yield('code')</p>
        <a href="/dashboard">Volver al panel</a>
    </main>
</body>
</html>

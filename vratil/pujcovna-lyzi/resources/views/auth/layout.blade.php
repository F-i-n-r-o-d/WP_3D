<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Půjčovna lyží</title>
</head>
<body>
    @include('auth.menu')
    <main>
        @yield('content')
    </main>
</body>
</html>

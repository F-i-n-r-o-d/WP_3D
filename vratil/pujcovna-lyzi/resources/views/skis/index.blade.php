<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nabídka lyží</title>
</head>
<body>
    @include('auth.menu')
    <main>
        <h1>Nabídka lyží</h1>
        @if ($skis->isEmpty())
            <p>V nabídce momentálně nejsou žádné lyže.</p>
        @else
            <ul>
                @foreach ($skis as $ski)
                    <li>
                        <strong>{{ $ski->name }}</strong>
                        · {{ $ski->type }}
                        · {{ $ski->length_cm }} cm
                    </li>
                @endforeach
            </ul>
        @endif
    </main>
</body>
</html>

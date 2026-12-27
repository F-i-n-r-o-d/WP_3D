<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <title>Přidat zákazníka</title>
</head>
<body>
    <h1>Přidat zákazníka</h1>

    @include('customers.form')

    <p><a href="{{ route('customers.index') }}">Zpět na seznam</a></p>
</body>
</html>
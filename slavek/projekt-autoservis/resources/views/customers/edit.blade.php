<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <title>Upravit zákazníka</title>
</head>
<body>
    <h1>Upravit zákazníka</h1>

    @include('customers.form')

    <p><a href="{{ route('customers.show', $customer) }}">Zrušit</a></p>
</body>
</html>
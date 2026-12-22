<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <main class="auth-page">
        <div class="auth-card">
            <h1>{{ $title }}</h1>
            <p>{{ $text }}</p>
            <a class="btn btn-primary" href="{{ url('/') }}">Go to the CRM</a>
        </div>
    </main>
</body>
</html>

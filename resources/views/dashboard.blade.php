<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard — Devilsberg Central Planning</title>
</head>
<body>
    <main>
        <h1>Welcome, {{ auth()->user()->name }}</h1>
        <p>Devilsberg Central Planning dashboard placeholder. The Vue SPA lands in a later sprint.</p>

        <form method="POST" action="{{ url('/logout') }}">
            @csrf
            <button type="submit">Log out</button>
        </form>
    </main>
</body>
</html>

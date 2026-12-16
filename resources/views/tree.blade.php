<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Ahnen</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/tree.js'])
</head>
<body>
    <header class="bar">
        <a class="brand" href="{{ route('tree') }}">Ahnen</a>
        <div class="search">
            <input id="q" type="search" placeholder="Person suchen" autocomplete="off" aria-label="Person suchen" aria-controls="results">
            <kbd class="search-hint">/</kbd>
            <ul id="results" role="listbox" hidden></ul>
        </div>
        <div class="seg" role="group" aria-label="Ansicht">
            <button data-mode="tafel" aria-pressed="true">Ahnentafel</button>
            <button data-mode="gesamt" aria-pressed="false">Gesamt</button>
        </div>
        <div class="seg" role="group" aria-label="Ausrichtung">
            <button data-dir="h" aria-pressed="true" aria-label="Horizontal" title="Horizontal (o)">↔</button>
            <button data-dir="v" aria-pressed="false" aria-label="Vertikal" title="Vertikal (o)">↕</button>
        </div>
        <a class="admin-link" href="{{ url('/admin') }}">Verwaltung</a>
    </header>

    <main class="layout">
        <section class="chart" id="chart" aria-label="Ahnentafel"></section>
        <aside class="panel" id="panel" aria-live="polite"></aside>
    </main>

    <footer class="keys">
        <span><kbd>/</kbd> suchen</span>
        <span><kbd class="k-up">→</kbd> Vater</span>
        <span><kbd>⇧</kbd><kbd class="k-up">→</kbd> Mutter</span>
        <span><kbd class="k-down">←</kbd> Kind</span>
        <span><kbd>e</kbd> Notiz</span>
        <span><kbd>g</kbd> Ansicht wechseln</span>
        <span><kbd>o</kbd> drehen</span>
        <span class="only-overview">ziehen = bewegen · Rad = zoomen · <kbd>0</kbd> alles</span>
    </footer>

    <script id="tree-data" type="application/json">@json($data)</script>
</body>
</html>

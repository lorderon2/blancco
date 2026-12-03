@extends('layout')
@section('title', 'Drukowanie etykiet')
@section('content')
<div class="page-head"><div><h1>Drukowanie etykiet</h1><p class="muted">Zebra GK420t · USB / sieć · etykieta 100 × 20 mm</p></div><button type="button" id="label-settings-open" class="button secondary" aria-haspopup="dialog" aria-controls="label-settings">Ustawienia drukarki</button></div>
<section class="card">
    <h2>Skanuj i drukuj</h2>
    <p class="muted">Ustaw w skanerze zakończenie skanu klawiszem Enter. Jeden skan zleca jedną etykietę. Poczekaj na potwierdzenie przed kolejnym skanem.</p>
    <form id="label-form" action="{{ route('labels.store') }}" method="post">
        @csrf
        <label for="label-serial">Serial Number</label>
        <input id="label-serial" name="serial" type="text" maxlength="100" required autocomplete="off" autofocus disabled>
        <label class="check label-today-only"><input id="label-today-only" name="today_only" type="checkbox" value="1" checked> Tylko instalacje z dzisiaj</label>
        <p id="label-history-warning" class="notice error" hidden>Drukowanie starszych etykiet jest włączone. Wydruk nie potwierdza dzisiejszej instalacji urządzenia.</p>
        <div class="label-print-actions"><button id="label-submit" type="submit" class="button primary" disabled>Drukuj etykietę</button></div>
    </form>
    <p id="label-status" role="status" aria-live="polite">Wybierz drukarkę w ustawieniach, aby rozpocząć.</p>
</section>
<dialog id="label-settings" class="label-settings" aria-labelledby="label-settings-title">
    <div class="page-head"><h2 id="label-settings-title">Ustawienia drukarki</h2><button type="button" id="label-settings-close" class="button secondary">Zamknij</button></div>
    <p>Zainstaluj i uruchom <a href="https://www.zebra.com/us/en/support-downloads/software/printer-software/browser-print.html" target="_blank" rel="noopener noreferrer">Zebra Browser Print dla Windows</a>. Dodaj drukarkę USB lub sieciową i zezwól tej stronie na dostęp w Browser Print oraz w przeglądarce. Używaj Chrome lub Edge.</p>
    <p>Załóż etykiety 100 × 20 mm i skalibruj nośnik w drukarce. Wybór drukarki zapamiętujemy w tej przeglądarce.</p>
    <label for="label-printer">Drukarka</label>
    <select id="label-printer"><option value="">Wybierz drukarkę</option></select>
    <button type="button" id="label-discover" class="button secondary">Wyszukaj drukarki</button>
    <p id="label-settings-status" role="status" aria-live="polite"></p>
</dialog>

<script src="{{ asset('label-printing.js') }}?v={{ filemtime(public_path('label-printing.js')) }}" defer></script>
@endsection

@extends('layout')
@section('title', 'Drukowanie etykiet')
@section('content')
<div class="page-head"><div><h1>Drukowanie etykiet</h1><p class="muted">Zebra GK420t · USB · etykieta 100 × 20 mm</p></div></div>
<section class="card">
    <h2>Drukarka na tym stanowisku</h2>
    <p>Zainstaluj i uruchom <a href="https://www.zebra.com/us/en/support-downloads/software/printer-software/browser-print.html" target="_blank" rel="noopener noreferrer">Zebra Browser Print dla Windows</a>. Dodaj drukarkę USB i zezwól tej stronie na dostęp w Browser Print oraz w przeglądarce. Używaj Chrome lub Edge.</p>
    <p>Załóż etykiety 100 × 20 mm i skalibruj nośnik w drukarce. Wybór drukarki zapamiętujemy w tej przeglądarce.</p>
    <label for="label-printer">Drukarka</label>
    <select id="label-printer"><option value="">Wybierz drukarkę USB</option></select>
    <button type="button" id="label-discover" class="button secondary">Wyszukaj drukarki</button>
</section>
<section class="card">
    <h2>Skanuj i drukuj</h2>
    <p class="muted">Ustaw w skanerze zakończenie skanu klawiszem Enter. Jeden skan zleca jedną etykietę. Poczekaj na potwierdzenie przed kolejnym skanem.</p>
    <form id="label-form" action="{{ route('labels.store') }}" method="post">
        @csrf
        <label for="label-serial">Serial Number</label>
        <input id="label-serial" name="serial" type="text" maxlength="100" required autocomplete="off" autofocus disabled>
        <button id="label-submit" type="submit" class="button primary" disabled>Drukuj etykietę</button>
    </form>
    <p id="label-status" role="status" aria-live="polite">Wyszukaj i wybierz drukarkę, aby rozpocząć.</p>
</section>
<script src="{{ asset('label-printing.js') }}?v={{ filemtime(public_path('label-printing.js')) }}" defer></script>
@endsection

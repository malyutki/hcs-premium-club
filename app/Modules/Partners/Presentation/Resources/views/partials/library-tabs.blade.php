{{-- Zakładki sekcji Biblioteki (plik 02, rozdział 9): produkty i "Dokumenty programu". $active: produkty albo dokumenty. --}}
<nav class="hc-panel-tabs" aria-label="{{ $t['biblioteka']['zakladki'] }}">
    <a href="/panel/biblioteka" @if ($active === 'produkty') aria-current="page" @endif>{{ $t['biblioteka']['zakladka_produkty'] }}</a>
    <a href="/panel/dokumenty" @if ($active === 'dokumenty') aria-current="page" @endif>{{ $t['biblioteka']['zakladka_dokumenty'] }}</a>
</nav>

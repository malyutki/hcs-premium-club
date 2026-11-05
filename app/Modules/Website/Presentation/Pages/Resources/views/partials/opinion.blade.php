<article class="hc-opinion" data-reveal>
    <p class="txt">@copy($opinia['tekst'])</p>
    <div class="who">
        @if ($opinia['portret'])
            <img class="hc-av s64" src="/img/hcds-portret-{{ $opinia['portret'] }}-128.jpg" width="64" height="64" alt="{{ $opinia['alt'] }}" loading="lazy" decoding="async">
        @else
            <span class="hc-av s64 hc-initials" role="img" aria-label="{{ $opinia['alt'] }}">{{ $opinia['inicjaly'] }}</span>
        @endif
        <div>
            <b>{{ $opinia['podpis'] }}</b>
            <a href="{{ $opinia['url'] }}" target="_blank" rel="noopener">{{ $opinia['link'] }}</a>
        </div>
    </div>
</article>

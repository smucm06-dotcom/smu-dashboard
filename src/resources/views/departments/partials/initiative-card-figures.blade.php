{{--
    The figures on a card that opens an initiative's or a campaign's page: its page's own banner cards, with
    the page's labels, each with an icon and colour (a rate with a bar under it). Worked out by
    App\Support\InitiativeCards\InitiativeCardFigures; used on a department's page and the Call Center page.
--}}
<div class="initiative-figures">
    @foreach($figures as $figure)
        <div class="initiative-figure is-{{ $figure['tone'] }}">
            <span class="initiative-figure-icon"><i data-lucide="{{ $figure['icon'] }}"></i></span>
            <span class="initiative-figure-label">{{ $figure['label'] }}</span>
            <span class="initiative-figure-value">{{ $figure['value'] }}</span>
            @if(($figure['bar'] ?? null) !== null)
                <span class="initiative-figure-bar" aria-hidden="true"><i style="width: {{ $figure['bar'] }}%"></i></span>
            @endif
        </div>
    @endforeach
</div>

@props(['topbar' => []])

@php
    // Display only: each page's controller sends its own "topbar" data.
    $title = $topbar['title'] ?? 'SMU Monitoring Portal';
    $description = $topbar['description'] ?? 'Monitor government initiatives, track departmental performance, and review field observations to strengthen public service delivery across Punjab.';
    $stats = $topbar['stats'] ?? [];
@endphp

<header class="app-topbar">

    <div class="topbar-left">

        <!-- Mobile navigation button only -->
        <button
            type="button"
            class="mobile-menu-btn"
            id="mobileSidebarToggleButton"
            onclick="toggleSidebar()"
            aria-label="Open navigation"
            aria-controls="appSidebar"
            aria-expanded="false"
        >
            <i data-lucide="menu"></i>
        </button>

        <div class="topbar-page-title">
            <h2>{{ $title }}</h2>

            <p class="topbar-description">
                {{ $description }}
            </p>
        </div>

    </div>

    <!-- DYNAMIC STATISTICS -->
    @if ($stats !== [])
        <div class="topbar-stats-grid" style="--topbar-stat-count: {{ count($stats) }}" aria-label="Page statistics">

            @foreach ($stats as $stat)
                {{-- A card can carry a small tag after its label (ECCE's "Visited twice": Impact). --}}
                <div @class(['topbar-stat-card', 'topbar-stat-card--tagged' => isset($stat['tag'])])>

                    <span class="topbar-stat-label">
                        {{ $stat['label'] }}
                        @isset($stat['tag'])
                            <span class="topbar-stat-tag">{{ $stat['tag'] }}</span>
                        @endisset
                    </span>

                    {{-- A page can send the figure already written ("87.1%"); otherwise it is a whole number. --}}
                    <strong class="topbar-stat-value" @isset($stat['id']) id="{{ $stat['id'] }}" @endisset>
                        {{ $stat['display'] ?? (($stat['value'] ?? null) === null ? '—' : number_format((float) $stat['value'])) }}
                    </strong>

                    {{-- Optional line under the figure. Only pages that send one show it. --}}
                    @isset($stat['info'])
                        <span class="topbar-stat-info" @isset($stat['id']) id="{{ $stat['id'] }}-sub" @endisset>{{ $stat['info'] }}</span>
                    @endisset

                    {{-- An optional second line (the call center pages). --}}
                    @isset($stat['extra'])
                        <span class="topbar-stat-info topbar-stat-extra" @isset($stat['id']) id="{{ $stat['id'] }}-x" @endisset>{{ $stat['extra'] }}</span>
                    @endisset

                </div>
            @endforeach

        </div>
    @endif

    <!-- CHIEF MINISTER PORTRAIT -->
    <div class="topbar-right">

        <div class="topbar-cm-frame">

            <img
                src="{{ asset('images/cm-topbar.jpeg') }}"
                alt="Chief Minister Punjab"
                class="topbar-cm-photo"
                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
            >

            <span class="topbar-cm-fallback" aria-hidden="true">
                CM
            </span>

        </div>

        <p class="topbar-cm-name">
            Maryam Nawaz Sharif
        </p>

        <p class="topbar-cm-role">
            Chief Minister, Punjab
        </p>

    </div>

</header>

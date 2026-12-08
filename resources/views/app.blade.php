<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#291c18">

        {{-- The site is light-mode only; cream matches the brand palette in app.css. --}}
        <style>
            html {
                background-color: #f3ebe3;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon-32x32.png" type="image/png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        {{--
            Only the two Latin fonts the first screen is set in are preloaded
            (Baskervville 400 and Montserrat 300); the other subsets load on demand.
        --}}
        @foreach (\App\Support\FontPreloads::latin() as $fontUrl)
            <link rel="preload" href="{{ $fontUrl }}" as="font" type="font/woff2" crossorigin>
        @endforeach

        @fonts

        {{-- The story hero's video thumbnail, chosen by the same screen width as the player. --}}
        @if (($page['component'] ?? null) === 'maison/story' && ($storyVideo = $page['props']['story']['hero']['video'] ?? null))
            <link rel="preload" as="image" href="{{ $storyVideo['desktop']['poster'] }}" media="(min-width: 768px)" fetchpriority="high">
            <link rel="preload" as="image" href="{{ $storyVideo['mobile']['poster'] }}" media="(max-width: 767.98px)" fetchpriority="high">
        @endif

        {{--
            The home hero's first picture (the video's thumbnail, or the
            photograph) starts downloading before React asks for it. The video
            itself waits until the page has loaded.
        --}}
        @if (($page['component'] ?? null) === 'maison/home')
            @if ($heroVideo = $page['props']['hero']['video'] ?? null)
                <link rel="preload" as="image" href="{{ $heroVideo['desktop']['poster'] }}" media="(orientation: landscape)" fetchpriority="high">
                <link rel="preload" as="image" href="{{ $heroVideo['mobile']['poster'] }}" media="(orientation: portrait)" fetchpriority="high">
            @elseif ($heroImage = $page['props']['hero']['imageUrl'] ?? null)
                <link rel="preload" as="image" href="{{ $heroImage }}" fetchpriority="high">
            @endif
        @endif

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            @include('seo.meta', ['seo' => $seo ?? null])
        </x-inertia::head>

        {{--
            The right light, and "once per session", decided before first paint so
            the opening never flashes the wrong colours or replays. The opening
            itself is in the server HTML, so it paints before any JavaScript runs.
            Mood follows Antwerp time (Europe/Brussels), not the visitor's clock.
            ?light=morning|afternoon|evening|night overrides for testing;
            ?intro=1 plays the opening again.
        --}}
        <script @if (\Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" @endif>
            (function () {
                var root = document.documentElement;

                try {
                    var forced = (location.search.match(/[?&]light=(morning|afternoon|evening|night)/) || [])[1];
                    var hour = Number(
                        new Intl.DateTimeFormat('en-GB', {
                            timeZone: 'Europe/Brussels',
                            hour: 'numeric',
                            hourCycle: 'h23',
                        }).format(new Date())
                    );

                    root.dataset.light = forced || (hour >= 5 && hour < 12 ? 'morning' : hour >= 12 && hour < 18 ? 'afternoon' : hour >= 18 && hour < 23 ? 'evening' : 'night');

                    if (!/[?&]intro(=|&|$)/.test(location.search) && sessionStorage.getItem('maison.opening.seen')) {
                        root.dataset.opening = 'seen';
                    }
                } catch (e) {
                    // Storage can be denied; the opening then simply plays.
                }
            })();
        </script>
    </head>
    <body class="antialiased">
        <x-inertia::app />

        {{-- The house, in the first HTML; React takes it over and removes it. --}}
        @if (($page['component'] ?? null) === 'maison/home')
            @include('opening-boot')
        @endif
        @php
            $consent = json_decode(request()->cookie('maison_consent', ''), true);
            $allowAnalytics = is_array($consent) && ($consent['analytics'] ?? false);
            $measurementId = config('services.analytics.measurement_id');
        @endphp
        @if ($allowAnalytics && filled($measurementId))
            <script @if (\Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" @endif async src="https://www.googletagmanager.com/gtag/js?id={{ $measurementId }}"></script>
            <script @if (\Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" @endif>
                window.dataLayer = window.dataLayer || [];
                function gtag(){dataLayer.push(arguments);}
                gtag('js', new Date());
                gtag('config', @json($measurementId));
            </script>
        @endif
    </body>
</html>

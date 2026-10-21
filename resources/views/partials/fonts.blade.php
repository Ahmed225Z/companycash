{{--
    Preloads only the face the first paint actually needs: the 400 weight of
    the script this page is written in. Everything else arrives through the
    unicode-range split in fonts.css, on demand.
--}}
@php($preload = \App\Support\Locale::isRtl() ? 'ibm-plex-sans-arabic-arabic-400' : 'plus-jakarta-sans-latin-variable')

<link rel="preload" href="{{ asset("fonts/{$preload}.woff2") }}" as="font" type="font/woff2" crossorigin>

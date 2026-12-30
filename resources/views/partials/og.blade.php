{{-- Karta Open Graph (podgląd linku w komunikatorach i serwisach społecznościowych).
     Obraz w PNG, bo część serwisów nie renderuje podglądu z WebP. --}}
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ url('/images/pensec-share.png') }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta property="og:type" content="{{ $type ?? 'website' }}">
<meta property="og:locale" content="pl_PL">
<meta property="og:site_name" content="Pensec">

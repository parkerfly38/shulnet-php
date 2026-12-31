@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ in_array($locale, ['he', 'ar'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $allowed ? $album->title : __('Photo Albums') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Arial, sans-serif; color: #111827; background: transparent; }
        .card { border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; background: #fff; }
        h2 { margin: 0 0 10px; font-size: 18px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 8px; }
        .grid a { display: block; aspect-ratio: 1; overflow: hidden; border-radius: 8px; background: #f3f4f6; }
        .grid img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .empty { color: #6b7280; font-size: 14px; }
        a.all { display: block; text-align: center; margin-top: 14px; padding: 8px; border-radius: 8px; background: #1e40af; color: #fff; text-decoration: none; font-weight: 600; font-size: 14px; }
    </style>
</head>
<body>
    <div class="card">
        @if (! $allowed)
            <p class="empty">{{ __('This album is for members.') }}</p>
            <a class="all" href="{{ route('photo-albums.show', $album->slug) }}" target="_top">{{ __('Log in to see it') }}</a>
        @else
            <h2>{{ $album->title }}</h2>
            @if ($photos->isEmpty())
                <p class="empty">{{ __('No photos yet.') }}</p>
            @else
                <div class="grid">
                    @foreach ($photos as $photo)
                        <a href="{{ route('photo-albums.show', $album->slug) }}?photo={{ $photo['id'] }}" target="_top"><img src="{{ $photo['thumb'] }}" alt="{{ $photo['alt'] ?: __('Photo :number', ['number' => $loop->iteration]) }}" loading="lazy"></a>
                    @endforeach
                </div>
                <a class="all" href="{{ route('photo-albums.show', $album->slug) }}" target="_top">{{ __('See the whole album') }}</a>
            @endif
        @endif
    </div>
</body>
</html>

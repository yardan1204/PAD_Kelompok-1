<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Campus Space</title>
    <link rel="icon" href="{{ asset('build/campus/favicon.ico') }}">
    {{ app(\Illuminate\Foundation\Vite::class)->useHotFile(storage_path('framework/campus.hot'))->useManifestFilename('manifest.json')('index.html', 'build/campus') }}
</head>
<body><div id="root"></div></body>
</html>

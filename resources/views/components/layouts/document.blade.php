@props(['title' => 'Controle de Serviços'])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
 <meta charset="utf-8">
 <meta name="viewport" content="width=device-width, initial-scale=1">
 <meta name="csrf-token" content="{{ csrf_token() }}">
 <title>{{ $title }}</title>
 @vite(['resources/css/app.css', 'resources/js/app.js'])
 @stack('styles')
</head>
<body class="flex min-h-dvh flex-col">
 <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-accent focus:p-3">Pular para o conteúdo</a>
 {{ $slot }}
 @stack('scripts')
</body>
</html>
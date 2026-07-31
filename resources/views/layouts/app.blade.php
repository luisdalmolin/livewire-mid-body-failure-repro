<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ $title ?? 'Livewire mid-body failure reproduction' }}</title>

        <style>
            :root {
                color-scheme: light;
                font-family: ui-sans-serif, system-ui, sans-serif;
            }

            body {
                background: #f8fafc;
                color: #0f172a;
                margin: 0;
            }

            button, a {
                font: inherit;
            }
        </style>

        @livewireStyles
    </head>
    <body>
        {{ $slot }}

        @livewireScripts
    </body>
</html>

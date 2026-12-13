{{-- Root HTML shell untuk seluruh aplikasi Inertia.js (Vue 3) --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        {{-- Encoding karakter dan viewport responsif --}}
        <meta charset="utf-ui-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- Token CSRF Laravel untuk keamanan request POST/PUT/DELETE --}}
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Judul halaman dinamis yang di-manage oleh komponen <Head> Inertia --}}
        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        {{-- Memuat bundle JS & CSS utama hasil build Vite (`resources/js/app.js` & `resources/css/app.css`) --}}
        @vite(['resources/js/app.js', 'resources/css/app.css'])
        {{-- Menyuntikkan tag <head> dinamis dari halaman Vue Inertia --}}
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        {{-- Root mount point tempat Inertia merender halaman Vue aktif --}}
        @inertia
    </body>
</html>

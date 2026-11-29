@props([
    'title' => null,
])

<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        @include('partials.head', ['title' => $title])
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-800 antialiased dark:bg-zinc-950 dark:text-zinc-200">
        <x-demo-banner />
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-brand-600 focus:px-4 focus:py-2 focus:text-white">
            Pular para o conteúdo
        </a>

        <header class="border-b border-zinc-200 bg-white/80 backdrop-blur dark:border-zinc-800 dark:bg-zinc-950/80">
            <nav aria-label="Principal" class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 rounded-md text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-white">
                    <x-app-logo-icon class="size-7 text-brand-600 dark:text-brand-300" aria-hidden="true" />
                    <span class="brand-wordmark text-2xl">{{ config('app.name') }}</span>
                </a>

                <div class="hidden items-center gap-6 text-sm font-medium text-zinc-600 md:flex dark:text-zinc-300">
                    <a href="{{ route('pricing') }}" class="rounded-md hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:hover:text-white">Planos</a>
                    <a href="{{ route('docs') }}" class="rounded-md hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:hover:text-white">Ajuda</a>
                    <a href="{{ route('demo-request') }}" class="rounded-md hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:hover:text-white">Demonstração</a>
                </div>

                <div class="flex items-center gap-3">
                    <a href="{{ route('login') }}" class="rounded-md px-2 py-1.5 text-sm font-medium text-zinc-600 hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-300 dark:hover:text-white">
                        Entrar
                    </a>
                    <a href="{{ route('demo-request') }}" class="rounded-full bg-brand-700 px-4 py-2 text-sm font-medium text-white hover:bg-brand-800 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600" data-test="nav-demo">
                        <span class="sm:hidden">Demonstração</span><span class="hidden sm:inline">Solicitar demonstração</span>
                    </a>
                </div>
            </nav>
        </header>

        <main id="main">
            {{ $slot }}
        </main>

        <footer class="border-t border-zinc-200 bg-champagne/60 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="mx-auto w-full max-w-6xl px-4 py-12 sm:px-6">
                <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="space-y-3">
                        <p class="flex items-center gap-2 text-zinc-900 dark:text-white">
                            <x-app-logo-icon class="size-6 text-brand-600 dark:text-brand-300" aria-hidden="true" />
                            <span class="brand-wordmark text-xl">{{ config('app.name') }}</span>
                        </p>
                        <p class="max-w-xs font-display text-lg italic text-zinc-700 dark:text-zinc-300">
                            {{ config('app.slogan') }}
                        </p>
                    </div>

                    <nav aria-label="Produto" class="space-y-3 text-sm">
                        <p class="font-medium text-zinc-900 dark:text-white">Produto</p>
                        <ul class="space-y-2">
                            <li><a href="{{ route('pricing') }}" class="rounded-md text-zinc-600 hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-400 dark:hover:text-white">Planos</a></li>
                            <li><a href="{{ route('docs') }}" class="rounded-md text-zinc-600 hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-400 dark:hover:text-white">Ajuda</a></li>
                            <li><a href="{{ route('register') }}" class="rounded-md text-zinc-600 hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-400 dark:hover:text-white">Criar conta</a></li>
                        </ul>
                    </nav>

                    <nav aria-label="Projeto" class="space-y-3 text-sm">
                        <p class="font-medium text-zinc-900 dark:text-white">Projeto</p>
                        <ul class="space-y-2">
                            <li><a href="{{ route('open-source') }}" class="rounded-md text-zinc-600 hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-400 dark:hover:text-white">Código aberto</a></li>
                            <li><a href="{{ config('app.repository_url') }}" rel="noopener" class="rounded-md text-zinc-600 hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-400 dark:hover:text-white">Projeto base (LibreNexus)</a></li>
                        </ul>
                    </nav>

                    <nav aria-label="Legal" class="space-y-3 text-sm">
                        <p class="font-medium text-zinc-900 dark:text-white">Legal</p>
                        <ul class="space-y-2">
                            <li><a href="{{ route('privacy') }}" class="rounded-md text-zinc-600 hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-400 dark:hover:text-white">Privacidade</a></li>
                            <li><a href="{{ route('terms') }}" class="rounded-md text-zinc-600 hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-400 dark:hover:text-white">Termos de uso</a></li>
                            <li><a href="{{ route('imprint') }}" class="rounded-md text-zinc-600 hover:text-zinc-900 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-400 dark:hover:text-white">Aviso legal</a></li>
                        </ul>
                    </nav>
                </div>

                <p class="mt-10 border-t border-zinc-200 pt-6 text-sm text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                    &copy; {{ date('Y') }} {{ config('app.name') }}. Construído sobre o LibreNexus, software livre MIT licensed.
                </p>
            </div>
        </footer>
    </body>
</html>

@php
    // The clinic whose identity the shell shows: the active tenant on
    // tenant routes, otherwise the user's current team (settings pages).
    $shellTeam = app(\App\Data\CurrentTenant::class)->get() ?? auth()->user()->currentTeam;
    $canManageClinic = $shellTeam !== null && (auth()->user()->teamRole($shellTeam)?->isAtLeast(\App\Enums\TeamRole::Admin) ?? false);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800" @if ($shellTeam) style="{{ $shellTeam->brand_color->cssVariables() }}" @endif>
        <x-demo-banner :team="$shellTeam" />
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <livewire:team-switcher />

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Clinic')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="users" :href="route('staff.index')" :current="request()->routeIs('staff.index')" wire:navigate>
                        {{ __('Staff') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="briefcase" :href="route('services.index')" :current="request()->routeIs('services.index')" wire:navigate>
                        {{ __('Services') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="calendar-days" :href="route('appointments.index')" :current="request()->routeIs('appointments.index')" wire:navigate>
                        {{ __('Appointments') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="calendar" :href="route('calendar.index')" :current="request()->routeIs('calendar.index')" wire:navigate>
                        {{ __('Calendar') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="user-group" :href="route('customers.index')" :current="request()->routeIs('customers.*')" wire:navigate>
                        {{ __('Clients') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @if ($canManageClinic)
                    <flux:sidebar.group :heading="__('Management')" class="grid">
                        <flux:sidebar.item icon="banknotes" :href="route('finance.index')" :current="request()->routeIs('finance.*')" wire:navigate>
                            {{ __('Finance') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="building-storefront" :href="route('clinic.settings')" :current="request()->routeIs('clinic.settings')" wire:navigate>
                            {{ __('Clinic settings') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="shield-check" :href="route('privacy.requests')" :current="request()->routeIs('privacy.requests')" wire:navigate>
                            {{ __('Privacy (LGPD)') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="credit-card" :href="route('billing.index')" :current="request()->routeIs('billing.*')" wire:navigate>
                            {{ __('Subscription') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                <flux:sidebar.item icon="book-open-text" :href="route('docs')" wire:navigate>
                    {{ __('Help') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        <livewire:create-team-modal />

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>

<?php

namespace App\Enums;

/**
 * Accent presets a clinic can pick in its settings. Each preset carries
 * the three shades the UI needs; every "solid" shade carries white text
 * at WCAG 2.1 AA (>= 4.5:1) and every "text" shade reads on white.
 */
enum BrandColor: string
{
    case Gold = 'gold';
    case Rose = 'rose';
    case Bronze = 'bronze';
    case Sage = 'sage';
    case Plum = 'plum';
    case Graphite = 'graphite';

    public function label(): string
    {
        return match ($this) {
            self::Gold => __('Soft gold'),
            self::Rose => __('Rosé'),
            self::Bronze => __('Bronze'),
            self::Sage => __('Sage'),
            self::Plum => __('Plum'),
            self::Graphite => __('Graphite'),
        };
    }

    /**
     * Solid accent (buttons, selected states), white text on top.
     */
    public function solid(): string
    {
        return match ($this) {
            self::Gold => '#775929',
            self::Rose => '#9c4a5c',
            self::Bronze => '#8a4b2a',
            self::Sage => '#4f6b55',
            self::Plum => '#6b3f6e',
            self::Graphite => '#3f3a35',
        };
    }

    /**
     * Light tint for soft surfaces behind the accent.
     */
    public function tint(): string
    {
        return match ($this) {
            self::Gold => '#f5ecd7',
            self::Rose => '#f7e6e9',
            self::Bronze => '#f6e7dd',
            self::Sage => '#e6eee7',
            self::Plum => '#f0e4f0',
            self::Graphite => '#ece9e5',
        };
    }

    /**
     * Inline CSS variables applying this preset to the clinic's screens:
     * the Flux accent plus the brand shades used for buttons, selected
     * states and soft surfaces. Gold is the Belivya default palette, so it
     * needs no override.
     */
    public function cssVariables(): string
    {
        if ($this === self::Gold) {
            return '';
        }

        $solid = $this->solid();
        $tint = $this->tint();

        return implode(' ', [
            "--color-accent: {$solid};",
            "--color-accent-content: {$solid};",
            '--color-accent-foreground: #ffffff;',
            "--color-brand-50: {$tint};",
            "--color-brand-100: {$tint};",
            "--color-brand-500: {$solid};",
            "--color-brand-600: {$solid};",
            "--color-brand-700: {$solid};",
            "--color-brand-800: {$solid};",
        ]);
    }
}

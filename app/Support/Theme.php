<?php

namespace App\Support;

use App\Models\User;

/**
 * Look of the pages of an organiser's competitions: club name, main colour
 * (and its darker shade, computed) and logo. Without settings: the Force
 * Occitane charter.
 */
final class Theme
{
    public const DEFAULT_NAME = 'Force Occitane';

    public const DEFAULT_COLOUR = '#D71920';

    public const DEFAULT_LOGO = 'images/logo-force-occitane.png';

    public function __construct(
        public readonly string $nom,
        public readonly string $couleur,
        private readonly ?User $owner = null,
    ) {}

    public static function default(): self
    {
        return new self(self::DEFAULT_NAME, self::DEFAULT_COLOUR);
    }

    public static function of(?User $user): self
    {
        if (! $user || (! $user->theme_nom && ! $user->theme_couleur && ! $user->theme_logo)) {
            return self::default();
        }

        return new self(
            $user->theme_nom ?: self::DEFAULT_NAME,
            $user->theme_couleur ?: self::DEFAULT_COLOUR,
            $user->theme_logo ? $user : null,
        );
    }

    /** The logo: the organiser's (versioned address, cached) or the default one. */
    public function logoUrl(): string
    {
        return $this->owner
            ? route('theme.logo', ['user' => $this->owner->id, 'v' => substr(md5($this->owner->theme_logo), 0, 10)])
            : asset(self::DEFAULT_LOGO);
    }

    /**
     * The logo inlined (data: URI), for documents rendered without the web
     * server (PDF). WebP falls back to the default logo (not read by dompdf).
     */
    public function logoDataUri(): string
    {
        if ($this->owner && in_array($this->owner->theme_logo_type, ['image/png', 'image/jpeg'], true)) {
            return "data:{$this->owner->theme_logo_type};base64,{$this->owner->theme_logo}";
        }

        return 'data:image/png;base64,'.base64_encode(file_get_contents(public_path(self::DEFAULT_LOGO)));
    }

    /** « 215 25 32 » : the colour for the CSS variables (Tailwind opacity syntax). */
    public function rgb(): string
    {
        return implode(' ', self::channels($this->couleur));
    }

    /** The darker shade (gradients, hovers): the colour mixed with 27 % black. */
    public function rgbDark(): string
    {
        return implode(' ', array_map(fn (int $c) => (int) round($c * 0.73), self::channels($this->couleur)));
    }

    /** « Force » + « Occitane » : the last word is shown in the colour. */
    public function nameParts(): array
    {
        $words = preg_split('/\s+/', trim($this->nom));
        $last = array_pop($words);

        return [implode(' ', $words), $last];
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function channels(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}

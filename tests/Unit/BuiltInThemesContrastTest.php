<?php

namespace Modules\Themes\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every built-in theme passes WCAG AA, in light and dark: text 4.5:1, interface parts 3:1.
 * The pairs follow core's Storybook "Design system/Colours" page, plus the ones sc-1384 asks for.
 *
 * Reads the JSON files only, so it needs no app.
 */
class BuiltInThemesContrastTest extends TestCase
{
    private const THEMES = ['beetroot', 'coffee', 'default', 'lollipop', 'mango', 'sushi', 'tomato'];

    /**
     * [text, background, minimum ratio, only in this mode]. Written like the classes components use:
     * `destructive/90` is that colour at 90%, `input/30 over card` is input at 30% laid over card,
     * and `#fff` is a literal colour.
     */
    private const PAIRS = [
        ['foreground', 'background', 4.5],
        ['foreground', 'card', 4.5],
        ['foreground', 'popover', 4.5],
        ['foreground', 'muted', 4.5],
        ['foreground', 'sidebar', 4.5],
        ['foreground', 'accent', 4.5],
        ['card-foreground', 'card', 4.5],
        ['popover-foreground', 'popover', 4.5],
        ['sidebar-foreground', 'sidebar', 4.5],
        // The sidebar group label: text-sidebar-foreground/70.
        ['sidebar-foreground/70', 'sidebar', 4.5],
        ['primary-foreground', 'primary', 4.5],
        // The dashboard's welcome card: text-primary-foreground/80 on bg-primary.
        ['primary-foreground/80', 'primary', 4.5],
        // Links: text-primary, on the page and on cards (the login form).
        ['primary', 'background', 4.5],
        ['primary', 'card', 4.5],
        ['secondary-foreground', 'secondary', 4.5],
        ['accent-foreground', 'accent', 4.5],
        ['destructive-foreground', 'destructive', 4.5],
        ['sidebar-primary-foreground', 'sidebar-primary', 4.5],
        ['sidebar-accent-foreground', 'sidebar-accent', 4.5],
        ['muted-foreground', 'background', 4.5],
        ['muted-foreground', 'card', 4.5],
        ['muted-foreground', 'muted', 4.5],
        ['muted-foreground', 'sidebar', 4.5],
        // Field errors and the invalid field's label: text-destructive, on the page and in cards.
        ['destructive', 'background', 4.5],
        ['destructive', 'card', 4.5],
        // The destructive Alert: text-destructive on bg-card, its description at /90.
        ['destructive/90', 'card', 4.5],
        // Inputs, textareas, input groups and select triggers fill with dark:bg-input/30 (light mode
        // has no fill). Their placeholder and addons are muted, typed text is foreground, and an
        // invalid field's text is destructive.
        ['foreground', 'input/30 over background', 4.5, 'dark'],
        ['foreground', 'input/30 over card', 4.5, 'dark'],
        ['muted-foreground', 'input/30 over background', 4.5, 'dark'],
        ['muted-foreground', 'input/30 over card', 4.5, 'dark'],
        ['destructive', 'input/30 over background', 4.5, 'dark'],
        ['destructive', 'input/30 over card', 4.5, 'dark'],
        // A select trigger inside an input group (the AI chat input): one input/30 fill over another.
        ['muted-foreground', 'input/30 over input/30 over background', 4.5, 'dark'],
        // The destructive Button: text-white on bg-destructive, dimmed to dark:bg-destructive/60 in dark
        // mode, on the page and in cards (Delete account).
        ['#fff', 'destructive', 4.5, 'light'],
        ['#fff', 'destructive/60 over background', 4.5, 'dark'],
        ['#fff', 'destructive/60 over card', 4.5, 'dark'],
        ['ring', 'background', 3.0],
        ['input', 'background', 3.0],
    ];

    public function test_exactly_the_seven_built_in_themes_ship(): void
    {
        $shipped = array_map(fn (string $file) => basename($file, '.json'), glob(self::dir().'/*.json') ?: []);
        sort($shipped);

        $this->assertSame(self::THEMES, $shipped);
    }

    /** @return iterable<string, array{string, string}> */
    public static function themeModes(): iterable
    {
        foreach (self::THEMES as $theme) {
            foreach (['light', 'dark'] as $mode) {
                yield "{$theme} {$mode}" => [$theme, $mode];
            }
        }
    }

    #[DataProvider('themeModes')]
    public function test_theme_passes_wcag_aa(string $theme, string $mode): void
    {
        $cssVars = json_decode((string) file_get_contents(self::dir()."/{$theme}.json"), true)['cssVars'];
        $vars = array_merge($cssVars['theme'] ?? [], $cssVars[$mode]);

        $failures = [];
        foreach (self::PAIRS as $pair) {
            [$text, $background, $minimum, $only] = $pair + [3 => null];
            if ($only !== null && $only !== $mode) {
                continue;
            }

            $bg = self::paint($background, $vars);
            $ratio = self::contrast(self::paint("{$text} over {$background}", $vars), $bg);

            if ($ratio < $minimum) {
                $failures[] = sprintf('%s on %s: %.2f < %.1f', $text, $background, $ratio, $minimum);
            }
        }

        $this->assertSame([], $failures);
    }

    public function test_it_reads_oklch_hex_and_hsl(): void
    {
        $this->assertEqualsWithDelta([1.0, 1.0, 1.0], self::toRgb('oklch(1 0 0)'), 0.001);
        $this->assertEqualsWithDelta([1.0, 0.0, 0.0], self::toRgb('oklch(62.8% 0.2577 29.23)'), 0.002);
        $this->assertEqualsWithDelta([1.0, 0.0, 0.0], self::toRgb('#f00'), 0.001);
        $this->assertEqualsWithDelta([0.0, 0.5, 0.0], self::toRgb('hsl(120 100% 25%)'), 0.001);
        $this->assertEqualsWithDelta(21.0, self::contrast([0, 0, 0], [1, 1, 1]), 0.001);
        $vars = ['white' => '#fff', 'black' => '#000'];
        $this->assertEqualsWithDelta([0.3, 0.3, 0.3], self::paint('white/30 over black', $vars), 0.001);
        $twice = self::paint('white/30 over white/30 over black', $vars);
        $this->assertEqualsWithDelta([0.51, 0.51, 0.51], $twice, 0.001);
    }

    private static function dir(): string
    {
        return dirname(__DIR__, 2).'/resources/themes';
    }

    /** @return array{float, float, float} sRGB, 0–1, clipped to the gamut */
    private static function toRgb(string $color): array
    {
        $color = strtolower(trim($color));

        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $color, $m)) {
            $hex = strlen($m[1]) === 3 ? preg_replace('/(.)/', '$1$1', $m[1]) : $m[1];

            return array_map(fn (string $c) => hexdec($c) / 255, str_split($hex, 2));
        }

        if (! preg_match('/^(oklch|hsl)\(([^)\/]+)/', $color, $m)) {
            throw new \InvalidArgumentException("Unsupported colour: {$color}");
        }

        $parts = preg_split('/[\s,]+/', trim($m[2]));
        $number = fn (string $v, float $percent) => str_ends_with($v, '%') ? (float) $v / 100 * $percent : (float) $v;

        if ($m[1] === 'hsl') {
            [$h, $s, $l] = [(float) $parts[0], $number($parts[1], 1), $number($parts[2], 1)];
            $f = function (int $n) use ($h, $s, $l): float {
                $k = fmod($n + $h / 30, 12);

                return $l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1));
            };

            return [$f(0), $f(8), $f(4)];
        }

        // OKLCH → OKLab → linear sRGB (Björn Ottosson's matrices).
        [$l, $c, $h] = [$number($parts[0], 1), $number($parts[1], 0.4), deg2rad((float) $parts[2])];
        [$a, $b] = [$c * cos($h), $c * sin($h)];
        $lms = [
            ($l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3,
            ($l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3,
            ($l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3,
        ];
        $linear = [
            4.0767416621 * $lms[0] - 3.3077115913 * $lms[1] + 0.2309699292 * $lms[2],
            -1.2684380046 * $lms[0] + 2.6097574011 * $lms[1] - 0.3413193965 * $lms[2],
            -0.0041960863 * $lms[0] - 0.7034186147 * $lms[1] + 1.7076147010 * $lms[2],
        ];

        return array_map(function (float $v): float {
            $v = max(0.0, min(1.0, $v));

            return $v <= 0.0031308 ? 12.92 * $v : 1.055 * $v ** (1 / 2.4) - 0.055;
        }, $linear);
    }

    /**
     * The colour a stack of layers shows, top first: `input/30 over card` is input at 30% laid over card.
     * Layers mix in sRGB, as browsers do.
     *
     * @param  array<string, string>  $vars
     * @return array{float, float, float}
     */
    private static function paint(string $layers, array $vars): array
    {
        $rgb = null;
        foreach (array_reverse(explode(' over ', $layers)) as $layer) {
            [$name, $percent] = explode('/', $layer) + [1 => '100'];
            $color = self::toRgb(str_starts_with($name, '#') ? $name : $vars[$name]);
            $rgb = $rgb === null ? $color : self::blend($color, $rgb, (int) $percent / 100);
        }

        return $rgb;
    }

    /** Text drawn at an opacity over its background, mixed in sRGB as browsers do. */
    private static function blend(array $fg, array $bg, float $opacity): array
    {
        return array_map(fn (float $f, float $b) => $f * $opacity + $b * (1 - $opacity), $fg, $bg);
    }

    private static function contrast(array $a, array $b): float
    {
        $luminance = function (array $rgb): float {
            $lin = array_map(fn (float $v) => $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $rgb);

            return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
        };
        [$hi, $lo] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }
}

import { describe, expect, it } from 'vitest';

interface ThemeJson {
    name: string;
    cssVars: {
        theme: Record<string, string>;
        light: Record<string, string>;
        dark: Record<string, string>;
    };
}

const themes = Object.values(
    import.meta.glob<ThemeJson>('../../themes/*.json', {
        eager: true,
        import: 'default',
    }),
);

type Rgb = [number, number, number];

/** oklch(L C H) → linear sRGB channels, clamped (Björn Ottosson's matrices). */
function oklchToLinear(value: string): Rgb {
    const [, l, pct, c, h] =
        value.match(/oklch\(\s*([\d.]+)(%?)\s+([\d.]+)\s+([\d.]+)/) ?? [];
    if (l === undefined) throw new Error(`Not an oklch colour: ${value}`);
    const L = Number(l) / (pct ? 100 : 1);
    const a = Number(c) * Math.cos((Number(h) * Math.PI) / 180);
    const b = Number(c) * Math.sin((Number(h) * Math.PI) / 180);
    const lc = (L + 0.3963377774 * a + 0.2158037573 * b) ** 3;
    const mc = (L - 0.1055613458 * a - 0.0638541728 * b) ** 3;
    const sc = (L - 0.0894841775 * a - 1.291485548 * b) ** 3;
    const clamp = (v: number) => Math.min(1, Math.max(0, v));

    return [
        clamp(4.0767416621 * lc - 3.3077115913 * mc + 0.2309699292 * sc),
        clamp(-1.2684380046 * lc + 2.6097574011 * mc - 0.3413193965 * sc),
        clamp(-0.0041960863 * lc - 0.7034186147 * mc + 1.707614701 * sc),
    ];
}

function luminance([r, g, b]: Rgb): number {
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(fg: string, bg: string): number {
    const [hi, lo] = [
        luminance(oklchToLinear(fg)),
        luminance(oklchToLinear(bg)),
    ].sort((x, y) => y - x);

    return (hi + 0.05) / (lo + 0.05);
}

const TEXT = 4.5;
const UI = 3;

/** [text, background, minimum]: the pairs components actually draw. */
const PAIRS: [string, string, number][] = [
    ['foreground', 'background', TEXT],
    ['muted-foreground', 'background', TEXT],
    ['muted-foreground', 'muted', TEXT],
    ['card-foreground', 'card', TEXT],
    ['popover-foreground', 'popover', TEXT],
    ['primary-foreground', 'primary', TEXT],
    ['secondary-foreground', 'secondary', TEXT],
    ['accent-foreground', 'accent', TEXT],
    ['destructive-foreground', 'destructive', TEXT],
    ['success-foreground', 'success', TEXT],
    ['warning-foreground', 'warning', TEXT],
    ['info-foreground', 'info', TEXT],
    ['link', 'background', TEXT],
    ['link', 'card', TEXT],
    ['success', 'card', TEXT],
    ['warning', 'card', TEXT],
    ['info', 'card', TEXT],
    ['destructive', 'card', TEXT],
    ['sidebar-foreground', 'sidebar', TEXT],
    ['sidebar-accent-foreground', 'sidebar-accent', TEXT],
    ['sidebar-primary-foreground', 'sidebar-primary', TEXT],
    ['ring', 'background', UI],
    ['border-strong', 'background', 1.2],
];

it('ships the default and six themes, each named by its look', () => {
    expect(themes.map((theme) => theme.name).sort()).toEqual([
        'clay',
        'coral',
        'default',
        'graphite',
        'mint',
        'ocean',
        'paper',
    ]);
});

describe.each(themes.map((theme) => [theme.name, theme] as const))(
    'the %s theme',
    (_, theme) => {
        for (const mode of ['light', 'dark'] as const) {
            const vars: Record<string, string> = theme.cssVars[mode];

            it(`sets every colour token in ${mode} mode`, () => {
                for (const [fg, bg] of PAIRS) {
                    expect(vars[fg], fg).toMatch(/^oklch\(/);
                    expect(vars[bg], bg).toMatch(/^oklch\(/);
                }
            });

            it.each(PAIRS)(`${mode}: %s on %s reaches %s:1`, (fg, bg, min) => {
                expect(contrast(vars[fg], vars[bg])).toBeGreaterThanOrEqual(
                    min,
                );
            });
        }

        it('names a heading font', () => {
            expect(theme.cssVars.theme['font-heading']).toBeTruthy();
        });

        // Left out, a theme keeps the edge of the one baked into the app's stylesheet.
        it('says whether its buttons stand on an edge', () => {
            expect(theme.cssVars.theme['button-edge']).toBe(
                theme.name === 'default' ? '3px' : '0px',
            );
        });
    },
);
